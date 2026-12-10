<?php

namespace Tests\Unit;

use App\Support\Text;
use Tests\TestCase;

class TextTest extends TestCase
{
    public function test_variant_keys_match_across_formats(): void
    {
        $this->assertSame(Text::stemKey('Costume Pain.mpeg'), Text::stemKey('Costume Pain.mpeg.flac'));
        $this->assertSame(Text::stemKey("we weren't the same.mp3"), Text::stemKey('we werent the same.flac'));
        $this->assertSame(Text::stemKey("when I'm gone.mp3"), Text::stemKey('when Im gone.flac'));
    }

    public function test_titles_are_inferred_from_filenames(): void
    {
        $this->assertSame('my song', Text::titleFromFilename('01 - my_song.mpeg.flac'));
    }
}
