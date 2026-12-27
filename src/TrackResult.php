<?php

namespace Songbook\Engine;

/**
 * The outcome of processing one song: either a final file name (inside the
 * output directory) or the error that stopped it.
 */
final readonly class TrackResult
{
    private function __construct(
        public bool $ok,
        public string $videoId,
        public ?string $file = null,
        public ?string $error = null,
        public bool $downloaded = false,
    ) {}

    public static function success(Song $song, string $file, bool $downloaded): self
    {
        return new self(true, $song->videoId, $file, null, $downloaded);
    }

    public static function failure(Song $song, string $error): self
    {
        return new self(false, $song->videoId, null, trim($error) !== '' ? trim($error) : 'unknown error');
    }
}
