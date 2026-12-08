<?php

namespace App\Backup;

use RuntimeException;

/**
 * Passphrase encryption for the .env copy inside a backup (it holds APP_KEY,
 * which decrypts mail credentials and MFA secrets). Argon2id derives the key,
 * XSalsa20-Poly1305 (secretbox) encrypts and authenticates.
 *
 * Format: "TKENV1" | salt (16) | nonce (24) | ciphertext.
 */
class EnvVault
{
    private const MAGIC = 'TKENV1';

    public static function available(): bool
    {
        return function_exists('sodium_crypto_pwhash') && defined('SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13');
    }

    public function encrypt(string $plain, string $passphrase): string
    {
        $this->ensure($passphrase);

        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $key = $this->key($passphrase, $salt);

        try {
            return self::MAGIC.$salt.$nonce.sodium_crypto_secretbox($plain, $nonce, $key);
        } finally {
            sodium_memzero($key);
        }
    }

    public function decrypt(string $blob, string $passphrase): string
    {
        $this->ensure($passphrase);

        $saltLength = SODIUM_CRYPTO_PWHASH_SALTBYTES;
        $nonceLength = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

        if (! str_starts_with($blob, self::MAGIC) || strlen($blob) < strlen(self::MAGIC) + $saltLength + $nonceLength + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new RuntimeException('The encrypted .env in this backup is damaged.');
        }

        $offset = strlen(self::MAGIC);
        $salt = substr($blob, $offset, $saltLength);
        $nonce = substr($blob, $offset + $saltLength, $nonceLength);
        $key = $this->key($passphrase, $salt);

        try {
            $plain = sodium_crypto_secretbox_open(substr($blob, $offset + $saltLength + $nonceLength), $nonce, $key);
        } finally {
            sodium_memzero($key);
        }

        if ($plain === false) {
            throw new RuntimeException('Wrong passphrase for the encrypted .env.');
        }

        return $plain;
    }

    private function key(string $passphrase, string $salt): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            $passphrase,
            $salt,
            SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE,
            SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE, // 64 MB: fits small servers

            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    private function ensure(string $passphrase): void
    {
        if (! self::available()) {
            throw new RuntimeException('The PHP sodium extension is needed to encrypt or decrypt the .env.');
        }

        if (mb_strlen($passphrase) < 12) {
            throw new RuntimeException('The backup passphrase must be at least 12 characters.');
        }
    }
}
