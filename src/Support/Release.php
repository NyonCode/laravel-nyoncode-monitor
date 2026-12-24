<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Support;

use Composer\InstalledVersions;

/** Which version of the application is running. */
final class Release
{
    public static function current(): ?string
    {
        $release = Settings::string('release');

        if ($release === '' && is_file($file = base_path('REVISION'))) {
            $release = trim((string) file_get_contents($file));
        }

        if ($release === '') {
            $release = substr((string) InstalledVersions::getRootPackage()['reference'], 0, 12);
        }

        return $release === '' ? null : mb_substr($release, 0, 100);
    }
}
