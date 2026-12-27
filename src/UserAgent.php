<?php

namespace Songbook\Engine;

/**
 * Identifies the engine to the metadata and lyrics providers (iTunes, Deezer,
 * MusicBrainz, lrclib). It is deliberately independent of whichever
 * application is running the pipeline.
 */
final class UserAgent
{
    public const VALUE = 'songbook-engine/0.1.0 (+https://github.com/a2way-com/songbook-engine)';

    private function __construct() {}
}
