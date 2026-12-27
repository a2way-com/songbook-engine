<?php

namespace Songbook\Engine;

use RuntimeException;

final readonly class Song
{
    /**
     * @param  string[]  $artists
     */
    public function __construct(
        public int $line,
        public string $videoId,
        public string $title,
        public string $album,
        public array $artists,
        public string $genre = '',
    ) {}

    public function url(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->videoId;
    }

    /**
     * A song whose metadata came from somewhere other than music.csv, such as
     * a shared YouTube link's own metadata. The CSV line number is unknown (0).
     *
     * @param  string[]  $artists
     */
    public static function fromMetadata(
        string $videoId,
        string $title,
        string $album = '',
        array $artists = [],
        string $genre = '',
    ): self {
        return new self(0, $videoId, $title, $album, array_values($artists), $genre);
    }

    /**
     * Read the CSV, dropping rows with an empty video ID or song title.
     * IDs, titles and artist names are trimmed.
     *
     * @return Song[]
     */
    public static function loadCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("cannot open {$path}");
        }

        $header = fgetcsv($handle, null, ',', '"', '');
        if ($header === false) {
            throw new RuntimeException("empty CSV: {$path}");
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        $header = array_map('trim', $header);
        $index = array_flip($header);

        $artistColumns = [];
        foreach ($header as $position => $column) {
            if (preg_match('/^Artist Name \d+$/', $column) === 1) {
                $artistColumns[] = $position;
            }
        }

        $songs = [];
        $line = 1;
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $line++;
            $value = static fn (string $column): string => trim((string) ($row[$index[$column] ?? -1] ?? ''));

            $videoId = $value('Video ID');
            $title = $value('Song Title');
            if ($videoId === '' || $title === '') {
                continue;
            }

            $artists = [];
            foreach ($artistColumns as $position) {
                $artist = trim((string) ($row[$position] ?? ''));
                if ($artist !== '') {
                    $artists[] = $artist;
                }
            }

            $songs[] = new self($line, $videoId, $title, $value('Album Title'), $artists, $value('Genre'));
        }
        fclose($handle);

        return $songs;
    }
}
