<?php

namespace App\Traits;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Compatible encryption-at-rest for secret string attributes.
 *
 * - setAttribute(): values for $encryptableAttributes are stored as
 *   'enc2:'.encrypt($value) on every write (unless already encrypted).
 * - getAttribute(): 'enc2:'-prefixed values are decrypted transparently;
 *   ANY other value is returned as-is so legacy PLAINTEXT rows written
 *   before this trait existed keep working without a backfill.
 *
 * Used by TenantWhatsappSettings and ConnectedWebsite for WhatsApp
 * credentials. Secrets must never be logged or serialized into API
 * responses — mask them at the presentation layer.
 */
trait EncryptsAttributes
{
    /** @var string[] Model attribute names encrypted at rest. */
    protected array $encryptableAttributes = [];

    protected string $encryptablePrefix = 'enc2:';

    public function setAttribute($key, $value)
    {
        if (
            in_array($key, $this->encryptableAttributes, true)
            && is_string($value)
            && $value !== ''
            && ! str_starts_with($value, $this->encryptablePrefix)
        ) {
            $value = $this->encryptablePrefix.Crypt::encryptString($value);
        }

        return parent::setAttribute($key, $value);
    }

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if (
            in_array($key, $this->encryptableAttributes, true)
            && is_string($value)
            && str_starts_with($value, $this->encryptablePrefix)
        ) {
            try {
                return Crypt::decryptString(substr($value, strlen($this->encryptablePrefix)));
            } catch (DecryptException $e) {
                \Illuminate\Support\Facades\Log::channel('ai')->warning('Encrypted attribute failed to decrypt', [
                    'model' => static::class,
                    'attribute' => $key,
                    // Never log the value itself.
                ]);

                return null;
            }
        }

        return $value;
    }

    /** Raw (still-encrypted) value for storage-level assertions/tests. */
    public function rawEncryptedAttribute(string $key): ?string
    {
        return $this->getAttributes()[$key] ?? null;
    }
}
