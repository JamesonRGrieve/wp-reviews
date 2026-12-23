<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews;

/** Encrypts what may not lie readable in a database or its backup (libsodium's secretbox). */
final readonly class Secret
{
    private string $key;

    public function __construct(#[\SensitiveParameter] string $passphrase)
    {
        $this->key = sodium_crypto_generichash("wp-reviews\0{$passphrase}", '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function lock(#[\SensitiveParameter] string $text): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($text, $nonce, $this->key));
    }

    /** @return string|null null when it was locked with another key, for example before the site's salts changed */
    public function unlock(string $locked): ?string
    {
        $raw = base64_decode($locked, true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $text = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );

        return $text === false ? null : $text;
    }
}
