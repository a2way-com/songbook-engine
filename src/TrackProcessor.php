<?php

namespace Songbook\Engine;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Turn one Song into a finished, tagged file in the output directory.
 *
 * The per-track orchestration with no CSV or console dependency: download
 * (unless the raw file is already there), find cover art, look up the extra
 * metadata and lyrics, tag with ffmpeg and AtomicParsley, then give the file
 * its final name.
 */
final class TrackProcessor
{
    public const STAGE_DOWNLOADING = 'downloading';

    public const STAGE_TAGGING = 'tagging';

    /**
     * Extensions accepted as an already downloaded audio file.
     */
    private const AUDIO_EXTENSIONS = ['m4a', 'mp3', 'webm', 'opus', 'ogg', 'flac', 'wav', 'aac', 'mp4'];

    public function __construct(
        private readonly string $stateDir,
        private readonly string $outputDir,
        private readonly ?string $archivePath = null,
        private readonly ?string $cookies = null,
        private readonly ?string $ffmpegLocation = null,
        private readonly ?string $atomicParsleyLocation = null,
        private readonly float $sleep = 1.0,
        private readonly bool $skipDownload = false,
    ) {}

    /**
     * @param  callable(string): void|null  $onStage  receives STAGE_* constants
     */
    public function process(Song $song, ?callable $onStage = null): TrackResult
    {
        $state = rtrim($this->stateDir, '/');
        $tmp = $state.'/tmp';
        $out = rtrim($this->outputDir, '/');
        $out = $out === '' ? '.' : $out;

        foreach ([$state, $tmp, $out] as $directory) {
            if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
                return TrackResult::failure($song, "cannot create {$directory}");
            }
        }

        $ytdlp = new YtDlp($this->cookies, $this->ffmpegLocation, $this->sleep);
        $src = $this->existingAudio($out, $song->videoId);
        $downloaded = false;

        if ($src === null && ! $this->skipDownload) {
            if ($onStage !== null) {
                $onStage(self::STAGE_DOWNLOADING);
            }
            $process = $ytdlp->download($song, $out, $this->archivePath);
            if (! $process->isSuccessful()) {
                return TrackResult::failure($song, $this->lastError($process));
            }
            $src = $this->existingAudio($out, $song->videoId);
            $downloaded = true;
        }
        if ($src === null) {
            return TrackResult::failure($song, 'no audio file');
        }

        if ($onStage !== null) {
            $onStage(self::STAGE_TAGGING);
        }

        $image = $this->existingImage($tmp, $song->videoId);
        if ($image === null) {
            // Prefer YouTube Music's album art over the video thumbnail.
            $art = new YtmArt;
            $url = $art->find($song);
            if ($url !== null && $art->download($url, $tmp.'/'.$song->videoId.'.jpg')) {
                $image = $tmp.'/'.$song->videoId.'.jpg';
            }
        }
        if ($image === null) {
            $ytdlp->thumbnail($song, $tmp);
            $image = $this->existingImage($tmp, $song->videoId);
        }

        $extension = pathinfo($src, PATHINFO_EXTENSION);
        // Stage the remux next to the audio so the final rename stays on one
        // filesystem, even when state and output live on different mounts.
        $tagged = $out.'/.'.$song->videoId.'.tagged.'.$extension;
        $tagger = new Tagger($this->ffmpegLocation, $this->atomicParsleyLocation);
        try {
            $tagger->tag(
                $src,
                $image,
                $song,
                $tagged,
                (new Lyrics)->find($song),
                (new Genre($state.'/genres.json'))->find($song),
                (new Metadata($state.'/metadata.json'))->find($song),
            );
        } catch (RuntimeException $e) {
            @unlink($tagged);
            $this->removeImage($image, $tmp);

            return TrackResult::failure($song, $e->getMessage());
        }

        if (! @rename($tagged, $src)) {
            @unlink($tagged);
            $this->removeImage($image, $tmp);

            return TrackResult::failure($song, 'cannot replace '.$src);
        }
        if ($image !== null) {
            @unlink($image);
        }

        $stem = Filename::pick($song->title, $song->album, $song->videoId, $this->usedStems($out, $src));
        $final = $out.'/'.$stem.'.'.$extension;
        if ($final !== $src && ! @rename($src, $final)) {
            return TrackResult::failure($song, 'cannot rename '.$src);
        }

        return TrackResult::success($song, $stem.'.'.$extension, $downloaded);
    }

    private function existingAudio(string $out, string $videoId): ?string
    {
        foreach (glob($out.'/'.$videoId.'.*') ?: [] as $path) {
            if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
                return $path;
            }
        }

        return null;
    }

    private function existingImage(string $tmp, string $videoId): ?string
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $path = $tmp.'/'.$videoId.'.'.$extension;
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Case-folded file name stems already taken in the output directory,
     * ignoring the source file being renamed (its video-ID stem is not a
     * finished name).
     *
     * @return array<string, true>
     */
    private function usedStems(string $out, string $except): array
    {
        $used = [];
        foreach (scandir($out) ?: [] as $entry) {
            if ($entry === '' || $entry[0] === '.' || ! is_file($out.'/'.$entry)) {
                continue;
            }
            if ($out.'/'.$entry === $except) {
                continue;
            }
            if (! in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), self::AUDIO_EXTENSIONS, true)) {
                continue;
            }
            $used[mb_strtolower(pathinfo($entry, PATHINFO_FILENAME))] = true;
        }

        return $used;
    }

    private function removeImage(?string $image, string $tmp): void
    {
        if ($image !== null && str_starts_with($image, $tmp.'/')) {
            @unlink($image);
        }
    }

    private function lastError(Process $process): string
    {
        $output = trim($process->getErrorOutput() ?: $process->getOutput());
        $lines = array_values(array_filter(preg_split('/\R/', $output) ?: []));

        return $lines === [] ? 'yt-dlp failed' : implode(' | ', array_slice($lines, -2));
    }
}
