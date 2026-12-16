<?php

declare(strict_types=1);

use Ogmdev\SymfonyQualityPreset\RectorPreset;

return RectorPreset::configure(__DIR__)
    ->withPaths(array_map(static fn (string $path): string => __DIR__.'/'.$path, require __DIR__.'/rector-paths.php'));
