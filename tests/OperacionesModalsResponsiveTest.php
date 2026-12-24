<?php

use Illuminate\Foundation\Testing\TestCase;
use Symfony\Component\Process\Process;

uses(TestCase::class);

test('operaciones e inventario mantienen un solo scroll y son responsivas en sus modales', function () {
    $chrome = getenv('CHROME_BINARY') ?: collect([
        'C:/Program Files/Google/Chrome/Application/chrome.exe',
        'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome',
    ])->first(fn (string $path): bool => is_file($path));
    if (! $chrome || ! is_file(public_path('build/manifest.json'))) {
        $this->markTestSkipped('Requires Chrome/Chromium and npm run build.');
    }

    $process = new Process(['node', base_path('tests/operaciones-modals-browser.mjs')], base_path(), ['CHROME_BINARY' => $chrome]);
    $process->setTimeout(300);
    $process->run();
    expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
    $results = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    expect($results)->toHaveCount(98);
    foreach ($results as $result) {
        expect($result['failures'])->toBeEmpty(
            $result['path'].' '.$result['width'].'x'.$result['height'].' '.$result['dialog'].': '.implode(', ', $result['failures']).' '.json_encode($result['metrics'], JSON_UNESCAPED_UNICODE),
        );
    }
});
