# Songbook engine

A small PHP library that turns a known song and a YouTube video ID into a tagged, named M4A file.

Give it seed metadata, an output directory and optional cookies; it downloads the audio, looks up cover art, lyrics and release details, embeds them, and gives the finished file a clean name. It has no framework or console dependency — the only runtime dependency is Symfony Process.

## Install

Add the repository and require the package in `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/a2way-com/songbook-engine"
        }
    ],
    "require": {
        "songbook/engine": "^0.1"
    }
}
```

## Usage

```php
use Songbook\Engine\Song;
use Songbook\Engine\TrackProcessor;

$processor = new TrackProcessor(
    stateDir: '/data/engine',       // caches, archive.txt, temporary covers and thumbnails
    outputDir: '/output',           // finished M4A files
    cookies: '/data/cookies.txt',   // optional
);

$song = Song::fromMetadata('dQw4w9WgXcQ', 'Title', 'Album', ['Artist']);

$result = $processor->process($song, function (string $stage): void {
    // 'downloading' or 'tagging'
});

if ($result->ok) {
    echo $result->file; // final file name inside outputDir
} else {
    echo $result->error;
}
```

`TrackProcessor` downloads the best audio stream as M4A (without re-encoding AAC), looks up artwork and lyrics, merges metadata from iTunes, Deezer and MusicBrainz, embeds everything with ffmpeg and AtomicParsley, and renames the file with `Filename::pick`.

Pass `archivePath` to keep yt-dlp's resumable download archive in `stateDir`; leave it `null` (the default) to download every request and let the calling application handle duplicates.

`Song::loadCsv()` reads CSV rows with `Video ID`, `Song Title`, `Album Title`, `Artist Name 1…` and an optional `Genre` column. `Song::fromMetadata()` builds a song whose title, album and artists came from elsewhere, such as a shared link's own metadata.

## Classes

- `TrackProcessor` / `TrackResult` – the end-to-end per-track pipeline.
- `Song` – the seed metadata for one video ID.
- `UserAgent` – the engine identity sent to upstream providers.
- `YtDlp`, `Tagger`, `YtmArt`, `Lyrics`, `Genre`, `Metadata`, `Deezer`, `MusicBrainz`, `TrackMetadata` – the tools the pipeline composes.
- `Filename`, `Text`, `TrackMatcher`, `FailedList` – naming, matching and bookkeeping helpers.

## Development

Requires PHP 8.3+ and Composer:

```sh
composer install
vendor/bin/pint --test
vendor/bin/pest
```

## License

MIT. See [LICENSE](LICENSE).
