<?php

use Songbook\Engine\Song;

it('reads the CSV, trims values and drops rows without an ID or title', function () {
    $path = tempnam(sys_get_temp_dir(), 'songs').'.csv';
    file_put_contents($path, "\xEF\xBB\xBFVideo ID,Song Title,Album Title,Artist Name 1,Artist Name 2\n"
        ." abc123 , Song , Album ,Artist One, Artist Two \n"
        ." ,No id,Album,A,\n"
        ."def456,,Album,B,\n"
        ."ghi789,Third,,\"Band, The\",\n");

    $songs = Song::loadCsv($path);
    unlink($path);

    expect($songs)->toHaveCount(2)
        ->and($songs[0]->videoId)->toBe('abc123')
        ->and($songs[0]->title)->toBe('Song')
        ->and($songs[0]->album)->toBe('Album')
        ->and($songs[0]->artists)->toBe(['Artist One', 'Artist Two'])
        ->and($songs[1]->videoId)->toBe('ghi789')
        ->and($songs[1]->album)->toBe('')
        ->and($songs[1]->artists)->toBe(['Band, The']);
});

it('builds a song from non-CSV metadata', function () {
    $song = Song::fromMetadata('vid1', 'Title', 'Album', ['Artist One', 'Artist Two'], 'Pop');

    expect($song->line)->toBe(0)
        ->and($song->videoId)->toBe('vid1')
        ->and($song->title)->toBe('Title')
        ->and($song->album)->toBe('Album')
        ->and($song->artists)->toBe(['Artist One', 'Artist Two'])
        ->and($song->genre)->toBe('Pop')
        ->and($song->url())->toBe('https://www.youtube.com/watch?v=vid1');
});

it('reads a Genre column when present', function () {
    $path = tempnam(sys_get_temp_dir(), 'songs').'.csv';
    file_put_contents($path, "Video ID,Song Title,Album Title,Artist Name 1,Genre\nvid1,Song,Album,Artist,Pop\n");

    $songs = Song::loadCsv($path);
    unlink($path);

    expect($songs[0]->genre)->toBe('Pop');
});
