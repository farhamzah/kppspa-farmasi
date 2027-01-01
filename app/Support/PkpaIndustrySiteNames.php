<?php

namespace App\Support;

class PkpaIndustrySiteNames
{
    public static function canonical(string $name): string
    {
        $key = preg_replace('/[^a-z0-9]+/', '', strtolower($name));

        // Verified company name. Do not merge other entities in the Holistic group.
        return in_array($key, ['ptholisticpurwakarta', 'ptholisticbiomedicine'], true)
            ? 'PT. Holistic Bio Medicine' : $name;
    }
}
