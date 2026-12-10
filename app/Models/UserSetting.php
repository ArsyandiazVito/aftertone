<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSetting extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public const ACCENTS = [
        'violet' => '#9B5CFF',
        'magenta' => '#F044A7',
        'cyan' => '#35D9F5',
        'amber' => '#FFB547',
        'lime' => '#B6F24A',
    ];

    public const DEFAULTS = [
        'theme' => 'obsidian',          // obsidian | oled
        'accent' => 'violet',
        'motion' => 'full',             // full | reduced
        'bg_video' => true,
        'visualizer' => true,
        'default_volume' => 80,
        'autoplay_next' => true,
        'history_paused' => false,
        'sidebar_collapsed' => false,
        'library_view' => 'grid',       // grid | list
        'library_sort' => 'recent',     // recent | alpha | artist | album | played
    ];

    public static function sanitize(array $in): array
    {
        $out = [];
        foreach ($in as $key => $value) {
            switch ($key) {
                case 'theme':
                    if (in_array($value, ['obsidian', 'oled'], true)) {
                        $out[$key] = $value;
                    }
                    break;
                case 'accent':
                    if (array_key_exists($value, self::ACCENTS)) {
                        $out[$key] = $value;
                    }
                    break;
                case 'motion':
                    if (in_array($value, ['full', 'reduced'], true)) {
                        $out[$key] = $value;
                    }
                    break;
                case 'library_view':
                    if (in_array($value, ['grid', 'list'], true)) {
                        $out[$key] = $value;
                    }
                    break;
                case 'library_sort':
                    if (in_array($value, ['recent', 'alpha', 'artist', 'album', 'played'], true)) {
                        $out[$key] = $value;
                    }
                    break;
                case 'default_volume':
                    $out[$key] = max(0, min(100, (int) $value));
                    break;
                case 'bg_video':
                case 'visualizer':
                case 'autoplay_next':
                case 'history_paused':
                case 'sidebar_collapsed':
                    $out[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    break;
            }
        }

        return $out;
    }
}
