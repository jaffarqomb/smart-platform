<?php

it('runs on Bahrain time', function () {
    expect(config('app.timezone'))->toBe('Asia/Bahrain');
});

it('takes today from the Bahrain date', function () {
    // Saturday 22:00 UTC is Sunday 01:00 in Bahrain.
    $this->travelTo('2026-12-26 22:00:00 UTC');

    expect(today()->toDateString())->toBe('2026-12-27');
});
