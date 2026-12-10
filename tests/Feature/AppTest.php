<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppTest extends TestCase
{
    use RefreshDatabase;

    private string $music;

    protected function setUp(): void
    {
        parent::setUp();
        $this->music = base_path('storage/framework/testing/music');
        @mkdir($this->music, 0755, true);
        config(['aftertone.music_path' => $this->music]);
    }

    private function track(array $attrs = []): Track
    {
        $file = $this->music.'/sample-'.uniqid().'.mp3';
        file_put_contents($file, str_repeat('A', 4096));
        $artist = Artist::findOrCreateByName('Test Artist');
        $album = Album::findOrCreateFor($artist, 'Test Album');
        $track = Track::create(array_merge([
            'album_id' => $album->id,
            'title' => 'Test Song',
            'duration' => 180,
            'file_path' => basename($file),
            'file_hash' => sha1_file($file),
            'file_size' => 4096,
            'format' => 'mp3',
            'mime' => 'audio/mpeg',
        ], $attrs));
        $track->artists()->sync([$artist->id => ['position' => 0]]);

        return $track;
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Welcome back');
        $this->get('/register')->assertOk()->assertSee('Create your account');
    }

    public function test_registration_and_login_flow(): void
    {
        $this->post('/register', [
            'name' => 'Listener',
            'email' => 'listener@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'terms' => '1',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect(route('login'));

        $this->post('/register', [
            'name' => 'Dup', 'email' => 'listener@example.com',
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'terms' => '1',
        ])->assertSessionHasErrors('email');

        $this->post('/login', ['email' => 'listener@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'listener@example.com', 'password' => 'secret123'])->assertRedirect(route('home'));
    }

    public function test_pages_render_for_a_listener(): void
    {
        $user = User::factory()->create();
        $track = $this->track();
        $this->actingAs($user);
        foreach (['/', '/search', '/search?q=Test', '/discover', '/library', '/library/liked', '/library/recent', '/playlists', '/stats', '/rewind', '/settings', '/album/'.$track->album_id, '/artist/'.$track->artists->first()->id] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/', ['X-Aftertone-Partial' => '1'])->assertOk()->assertSee('id="page"', false)->assertDontSee('<html', false);
    }

    public function test_stream_supports_range_requests_and_requires_auth(): void
    {
        $track = $this->track();
        $this->get('/stream/'.$track->id)->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $full = $this->get('/stream/'.$track->id);
        $full->assertOk();
        $this->assertSame('bytes', $full->headers->get('Accept-Ranges'));

        $partial = $this->get('/stream/'.$track->id, ['Range' => 'bytes=0-99']);
        $partial->assertStatus(206);
        $this->assertSame('bytes 0-99/4096', $partial->headers->get('Content-Range'));
    }

    public function test_large_ranges_are_served_in_chunks(): void
    {
        config(['aftertone.stream_chunk_kb' => 256]);
        $file = $this->music.'/big.mp3';
        file_put_contents($file, str_repeat('B', 600 * 1024));
        $track = $this->track(['file_path' => 'big.mp3', 'file_hash' => sha1_file($file), 'file_size' => 600 * 1024]);
        $this->actingAs(User::factory()->create());

        $res = $this->get('/stream/'.$track->id, ['Range' => 'bytes=0-']);
        $res->assertStatus(206);
        $this->assertSame('bytes 0-262143/614400', $res->headers->get('Content-Range'));
        $this->get('/stream/'.$track->id, ['Range' => 'bytes=999999-'])->assertStatus(416);
    }

    public function test_readiness_probe_and_https_behind_tunnel(): void
    {
        $this->getJson('/aftertone/ready')->assertOk()->assertJson(['app' => 'aftertone', 'database' => true]);

        // cloudflared connects from 127.0.0.1 and sends X-Forwarded-Proto: https
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'Host' => 'demo.trycloudflare.com'])
            ->getJson('/aftertone/ready')->assertJson(['https' => true]);
        $this->get('/login', ['X-Forwarded-Proto' => 'https'])->assertOk();
    }

    public function test_youtube_tracks_are_never_streamed_from_disk(): void
    {
        $this->actingAs(User::factory()->create());
        $track = $this->track(['source' => 'youtube', 'external_id' => 'dQw4w9WgXcQ', 'file_path' => 'youtube:dQw4w9WgXcQ', 'file_hash' => sha1('yt'), 'format' => 'youtube']);
        $this->get('/stream/'.$track->id)->assertNotFound();
        $this->assertNull($track->fresh()->toPlayer()['stream']);
        $this->assertSame('dQw4w9WgXcQ', $track->fresh()->toPlayer()['youtube_id']);
    }

    public function test_private_playlists_are_protected(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = $owner->playlists()->create(['name' => 'Secret', 'is_public' => false]);

        $this->actingAs($other)->get('/playlist/'.$playlist->id)->assertForbidden();
        $this->actingAs($other)->postJson('/api/playlists/'.$playlist->id.'/tracks', ['track_ids' => [1]])->assertForbidden();
        $this->actingAs($owner)->get('/playlist/'.$playlist->id)->assertOk();
    }

    public function test_listening_is_counted_once_per_session(): void
    {
        $user = User::factory()->create();
        $track = $this->track();
        $this->actingAs($user);
        foreach ([10, 35, 40] as $sec) {
            $this->postJson('/api/listens', ['session_key' => 'abc-1', 'track_id' => $track->id, 'listened' => $sec])->assertOk();
        }
        $this->assertSame(1, $track->fresh()->play_count);
        $this->assertDatabaseCount('listens', 1);
    }

    public function test_admin_routes_are_forbidden_for_listeners(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/import')->assertOk();
    }

    public function test_media_route_blocks_path_traversal(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/media/artwork/..%2F..%2F.env')->assertNotFound();
        $this->get('/media/secret/file.jpg')->assertNotFound();
    }
}
