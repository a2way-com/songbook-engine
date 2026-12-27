<?php

use Songbook\Engine\UserAgent;

it('identifies the engine rather than a consumer app', function () {
    expect(UserAgent::VALUE)->toBe('songbook-engine/0.1.0 (+https://github.com/a2way-com/songbook-engine)')
        ->and(UserAgent::VALUE)->not->toContain('Laravel Zero');
});
