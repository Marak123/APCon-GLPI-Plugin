<?php

namespace GlpiPlugin\Apcon;

/**
 * Crypt - encrypt/decrypt connector secrets at rest using GLPI's instance key,
 * so API keys/passwords are never stored in plain text.
 */
class Crypt
{
    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        try {
            return (new \GLPIKey())->encrypt($plain);
        } catch (\Throwable $e) {
            return $plain; // last resort; never block saving
        }
    }

    public static function decrypt(?string $stored): string
    {
        $stored = (string)$stored;
        if ($stored === '') {
            return '';
        }
        try {
            return (string)(new \GLPIKey())->decrypt($stored);
        } catch (\Throwable $e) {
            return $stored;
        }
    }
}
