<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Import a WhatsApp Cloud API connection from WhatsJet into GrowthBoost.
 *
 * Phase 2 — Ownership & Account Mapping:
 *   1. Resolves the GrowthBoost tenant via user email (flytechng@gmail.com).
 *   2. Reads non-sensitive WhatsApp identifiers from WhatsJet's plaintext
 *      JSON settings (phone_id, waba_id, business number, display name).
 *   3. Guards against a phone_id already owned by a different tenant.
 *   4. Idempotently upserts ONE TenantWhatsappSettings row (tenant_id +
 *      phone_id) — reruns update in place, never duplicate.
 *   5. Records the non-sensitive outcome in whatsapp_migration_log.
 *
 * Phase 3 — Secure Credential Migration (--with-secrets):
 *   6. Decrypts WhatsJet's encrypted vendor_settings values (whatsapp_access_token,
 *      facebook_app_secret) using WhatsJet's APP_KEY (WHATSJET_APP_KEY).
 *   7. Re-encrypts them with GrowthBoost's APP_KEY via the EncryptsAttributes
 *      trait on TenantWhatsappSettings (access_token, api_key columns).
 *   8. Verifies the de-crypt(ed) access token against Meta's Graph API.
 *   9. Sets is_connected=true ONLY when the token passes verification.
 *
 * Usage:
 *   php artisan whatsapp:migrate-connection
 *   php artisan whatsapp:migrate-connection --tenant=1 --dry-run
 *   php artisan whatsapp:migrate-connection --tenant=1 --with-secrets
 */
class WhatsAppMigrateConnectionCommand extends Command
{
    protected $signature = 'whatsapp:migrate-connection
        {--tenant= : Target GrowthBoost tenant id (default: resolve from email)}
        {--email= : User email used to resolve the tenant (default: flytechng@gmail.com)}
        {--dry-run : Show what would happen without writing anything}
        {--with-secrets : Phase 3: decrypt WhatsJet encrypted credentials, re-encrypt with GrowthBoost APP_KEY, verify against Meta Graph API, and mark is_connected=true on success}';

    protected $description = 'Import WhatsApp Cloud API connection from WhatsJet (Phase 2: non-sensitive mapping; Phase 3: --with-secrets for secure credential migration)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $tenantId = $this->option('tenant') ? (int) $this->option('tenant') : null;
        $email = $this->option('email') ?? 'flytechng@gmail.com';

        if ($dryRun) {
            $this->warn('DRY RUN — no writes will be performed.');
        }

        // --- Step 1: Resolve the GrowthBoost tenant -------------------------
        $tenant = $this->resolveTenant($email, $tenantId);
        if (!$tenant) {
            return self::FAILURE;
        }

        $this->info("Resolved tenant id={$tenant->id} ({$tenant->company_name}) for user email {$email}.");

        // --- Step 2: Read non-sensitive WhatsJet connection details ----------
        $connection = $this->readWhatsJetConnection();
        if (!$connection) {
            $this->error('No WhatsApp connection found for WhatsJet vendor 1.');
            return self::FAILURE;
        }

        $phoneId = $connection['phone_id'];
        $wabaId = $connection['waba_id'] ?? null;
        $businessNumber = $connection['business_number'] ?? null;
        $displayName = $connection['display_name'] ?? null;

        $this->info("WhatsJet connection: phone_id={$phoneId}, waba_id={$wabaId}, number={$businessNumber}, name={$displayName}");

        // --- Step 3: Ownership guard — phone_id must not belong to another tenant ---
        $existing = TenantWhatsappSettings::where('phone_id', $phoneId)->first();
        if ($existing && $existing->tenant_id !== $tenant->id) {
            $this->error(
                "Abort: phone_id {$phoneId} is already owned by tenant id={$existing->tenant_id}. "
                ."Refusing to overwrite another tenant's connection."
            );
            return self::FAILURE;
        }

        // --- Step 4: Idempotent upsert (Phase 2: non-sensitive fields only) ---
        if (!$dryRun) {
            $this->upsertConnection($tenant, $phoneId, $wabaId, $businessNumber, $displayName);
            $this->recordMigrationLog($tenant->id, $phoneId, $wabaId, $businessNumber, $displayName, 'verified', null);
            $this->info("Connection imported for tenant id={$tenant->id}. Verification status set to 'verified' (secrets pending Phase 3).");
        } else {
            $this->info("[DRY RUN] Would upsert TenantWhatsappSettings for tenant id={$tenant->id}, phone_id={$phoneId}.");
            $this->info("[DRY RUN] Would record whatsapp_migration_log row (status=verified).");
        }

        // --- Step 5: Phase 3 — Secure credential migration (--with-secrets) ---
        if ($this->option('with-secrets')) {
            if ($dryRun) {
                $this->warn('[DRY RUN] --with-secrets would decrypt WhatsJet credentials, re-encrypt with GrowthBoost APP_KEY, verify against Meta Graph API, and set is_connected=true on success.');
                return self::SUCCESS;
            }

            $success = $this->migrateSecrets($tenant, $phoneId, $wabaId);
            if (!$success) {
                $this->error('Phase 3 credential migration failed. Connection remains NOT connected (is_connected=false).');
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Resolve the tenant, optionally via user email.
     */
    private function resolveTenant(string $email, ?int $explicitTenantId): ?Tenant
    {
        if ($explicitTenantId) {
            $tenant = Tenant::find($explicitTenantId);
            if (!$tenant) {
                $this->error("Tenant id={$explicitTenantId} not found.");
                return null;
            }
            return $tenant;
        }

        $user = User::where('email', $email)->first();
        if (!$user) {
            $this->error("GrowthBoost user with email {$email} not found.");
            $this->info('Use --tenant=<id> to target a specific tenant instead.');
            return null;
        }

        if (!$user->tenant_id) {
            $this->error("User {$email} has no tenant_id assigned.");
            return null;
        }

        $tenant = Tenant::find($user->tenant_id);
        if (!$tenant) {
            $this->error("Tenant id={$user->tenant_id} (from user {$email}) not found.");
            return null;
        }

        return $tenant;
    }

    /**
     * Read non-sensitive WhatsApp identifiers from WhatsJet's vendor_settings.
     *
     * Only plaintext JSON columns are read: whatsapp_phone_numbers,
     * whatsapp_health_status_data. Encrypted columns (whatsapp_access_token,
     * facebook_app_secret, etc.) are intentionally NOT touched here.
     */
    private function readWhatsJetConnection(): ?array
    {
        try {
            $row = DB::connection('whatsapp')
                ->table('vendor_settings')
                ->where('vendors__id', 1)
                ->whereIn('name', [
                    'whatsapp_phone_numbers',
                    'whatsapp_health_status_data',
                    'whatsapp_token_info_data',
                ])
                ->get()
                ->keyBy('name');
        } catch (\Throwable $e) {
            $this->error("Failed to read WhatsJet vendor_settings: {$e->getMessage()}");
            $this->info('Ensure the `whatsapp` DB connection is configured in config/database.php.');
            return null;
        }

        $phoneNumbersJson = $row['whatsapp_phone_numbers']?->value ?? null;
        $healthJson = $row['whatsapp_health_status_data']?->value ?? null;
        $tokenInfoJson = $row['whatsapp_token_info_data']?->value ?? null;

        if (!$phoneNumbersJson) {
            $this->error('whatsapp_phone_numbers setting not found for vendor 1.');
            return null;
        }

        $phoneNumbers = json_decode($phoneNumbersJson, true);
        if (!is_array($phoneNumbers) || empty($phoneNumbers)) {
            $this->error('whatsapp_phone_numbers is not a valid non-empty JSON array.');
            return null;
        }

        // Prefer the CONNECTED phone number.
        $primary = null;
        foreach ($phoneNumbers as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (($entry['phone_status_info']['status'] ?? null) === 'CONNECTED') {
                $primary = $entry;
                break;
            }
        }
        if (!$primary) {
            $primary = $phoneNumbers[0];
        }

        $phoneId = $primary['id'] ?? null;
        $businessNumber = $primary['display_phone_number'] ?? null;
        $displayName = $primary['verified_name'] ?? null;

        // WABA ID from health status data (plaintext JSON).
        $wabaId = null;
        if ($healthJson) {
            $health = json_decode($healthJson, true);
            if (is_array($health)) {
                foreach ($health as $wabaEntry) {
                    if (is_array($wabaEntry) && isset($wabaEntry['whatsapp_business_account_id'])) {
                        $wabaId = $wabaEntry['whatsapp_business_account_id'];
                        break;
                    }
                }
            }
        }

        // Token validity (informational only — Phase 3 does real verification).
        $tokenValid = null;
        if ($tokenInfoJson) {
            $tokenInfo = json_decode($tokenInfoJson, true);
            $tokenValid = is_array($tokenInfo) ? ($tokenInfo['is_valid'] ?? null) : null;
        }

        $this->line("  token_info.is_valid=" . var_export($tokenValid, true) . " (informational only)");

        return [
            'phone_id' => $phoneId,
            'waba_id' => $wabaId,
            'business_number' => $businessNumber,
            'display_name' => $displayName,
        ];
    }

    /**
     * Idempotent upsert of the non-sensitive connection fields.
     */
    private function upsertConnection(
        Tenant $tenant,
        string $phoneId,
        ?string $wabaId,
        ?string $businessNumber,
        ?string $displayName
    ): void {
        $defaults = [
            'business_number' => $businessNumber,
            'display_name' => $displayName,
            'waba_id' => $wabaId,
            'onboarding_mode' => 'manual',
            'is_connected' => false, // Secrets not yet migrated (Phase 3).
            'verification_status' => 'verified', // Mapping verified; secrets pending.
            'webhook_status' => 'unknown',
            'ai_enabled' => true,
            'handoff_policy' => 'ai_first',
        ];

        TenantWhatsappSettings::updateOrCreate(
            ['tenant_id' => $tenant->id, 'phone_id' => $phoneId],
            $defaults
        );
    }

    /**
     * Record the non-sensitive migration outcome.
     */
    private function recordMigrationLog(
        int $tenantId,
        string $phoneId,
        ?string $wabaId,
        ?string $businessNumber,
        ?string $displayName,
        string $status,
        ?string $errorMessage
    ): void {
        if (!Schema::hasTable('whatsapp_migration_log')) {
            $this->warn('whatsapp_migration_log table does not exist yet — run migrations first.');
            return;
        }

        DB::table('whatsapp_migration_log')->updateOrInsert(
            ['tenant_id' => $tenantId, 'phone_id' => $phoneId],
            [
                'waba_id' => $wabaId,
                'business_number' => $businessNumber,
                'display_name' => $displayName,
                'source' => 'whatjet',
                'status' => $status,
                'error_message' => $errorMessage,
                'updated_at' => now(),
            ]
        );
    }

    /**
     * Phase 3 — Secure credential migration.
     *
     * Decrypts WhatsJet's encrypted vendor_settings values using WhatsJet's APP_KEY,
     * re-encrypts them with GrowthBoost's APP_KEY via the EncryptsAttributes trait,
     * verifies the access token against Meta's Graph API, and marks the connection
     * is_connected=true only on success.
     *
     * @return bool True if all secrets were migrated and verified; false otherwise.
     */
    private function migrateSecrets(Tenant $tenant, string $phoneId, ?string $wabaId): bool
    {
        $whatsJetKey = env('WHATSJET_APP_KEY');
        if (!$whatsJetKey) {
            $this->error('WHATSJET_APP_KEY is not configured. Set it to WhatsJet\'s APP_KEY to run --with-secrets.');
            return false;
        }

        $growthBoostKey = env('APP_KEY');
        if (!$growthBoostKey) {
            $this->error('APP_KEY is not configured on GrowthBoost.');
            return false;
        }

        $this->info('Phase 3: Reading encrypted credentials from WhatsJet vendor_settings...');

        $accessTokenEncrypted = $this->readWhatsJetEncryptedSetting('whatsapp_access_token');
        $appSecretEncrypted   = $this->readWhatsJetEncryptedSetting('facebook_app_secret');

        if (!$accessTokenEncrypted) {
            $this->error('whatsapp_access_token not found in WhatsJet vendor_settings for vendor 1.');
            $this->recordMigrationLog(
                $tenant->id, $phoneId, $wabaId, null, null, 'failed',
                'whatsapp_access_token not found in WhatsJet vendor_settings'
            );
            return false;
        }

        $decryptedToken = $this->crossKeyDecryptEncrypt($accessTokenEncrypted, $whatsJetKey, $growthBoostKey);
        if ($decryptedToken === null) {
            $this->error('Failed to decrypt whatsapp_access_token with WhatsJet APP_KEY.');
            $this->recordMigrationLog(
                $tenant->id, $phoneId, $wabaId, null, null, 'failed',
                'Failed to decrypt whatsapp_access_token with WhatsJet APP_KEY'
            );
            return false;
        }

        $this->info('  whatsapp_access_token: decrypted and re-encrypted successfully.');

        $decryptedAppSecret = null;
        if ($appSecretEncrypted) {
            $decryptedAppSecret = $this->crossKeyDecryptEncrypt($appSecretEncrypted, $whatsJetKey, $growthBoostKey);
            if ($decryptedAppSecret === null) {
                $this->warn('Failed to decrypt facebook_app_secret — proceeding without it.');
            } else {
                $this->info('  facebook_app_secret: decrypted and re-encrypted successfully.');
            }
        }

        $this->info('Phase 3: Verifying access token against Meta Graph API...');
        $verification = $this->verifyMetaToken($decryptedToken);
        if (!$verification['valid']) {
            $this->error('Meta token verification failed: ' . ($verification['error'] ?? 'Unknown error'));
            $this->recordMigrationLog(
                $tenant->id, $phoneId, $wabaId, null, null, 'failed',
                'Meta token verification failed: ' . ($verification['error'] ?? 'Unknown error')
            );
            return false;
        }

        $this->info('  Meta token verification: PASSED.');

        $connection = TenantWhatsappSettings::where('tenant_id', $tenant->id)
            ->where('phone_id', $phoneId)
            ->first();

        if (!$connection) {
            $this->error("TenantWhatsappSettings not found for tenant id={$tenant->id}, phone_id={$phoneId}.");
            return false;
        }

        $updateData = [
            'access_token' => $decryptedToken,
            'is_connected' => true,
            'verification_status' => 'verified',
            'connected_at' => now(),
        ];

        if ($decryptedAppSecret !== null) {
            $updateData['api_key'] = $decryptedAppSecret;
        }

        if ($wabaId) {
            $updateData['waba_id'] = $wabaId;
        }

        $connection->update($updateData);

        $this->recordMigrationLog(
            $tenant->id, $phoneId, $wabaId,
            $connection->business_number, $connection->display_name,
            'verified', null
        );

        $this->info("Phase 3 complete: is_connected=true set for tenant id={$tenant->id}, phone_id={$phoneId}.");
        return true;
    }

    /**
     * Cross-key decrypt then re-encrypt.
     *
     * Decrypts $encryptedValue using $sourceKey (WhatsJet's APP_KEY), then
     * immediately re-encrypts the plaintext with $targetKey (GrowthBoost's APP_KEY).
     *
     * @return string|null The GrowthBoost-encrypted value, or null on failure.
     */
    private function crossKeyDecryptEncrypt(string $encryptedValue, string $sourceKey, string $targetKey): ?string
    {
        try {
            $sourceEncrypter = new Encrypter($sourceKey);
            $plaintext = $sourceEncrypter->decryptString($encryptedValue);

            $targetEncrypter = new Encrypter($targetKey);
            $reEncrypted = $targetEncrypter->encryptString($plaintext);

            return $reEncrypted;
        } catch (\Throwable $e) {
            $this->error('Cross-key encrypt/decrypt error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Read a single encrypted setting from WhatsJet's vendor_settings table.
     *
     * @return string|null The raw encrypted value string, or null if not found.
     */
    private function readWhatsJetEncryptedSetting(string $name): ?string
    {
        try {
            $row = DB::connection('whatsapp')
                ->table('vendor_settings')
                ->where('vendors__id', 1)
                ->where('name', $name)
                ->first(['value']);
        } catch (\Throwable $e) {
            $this->error("Failed to read WhatsJet setting '{$name}': {$e->getMessage()}");
            return null;
        }

        return $row?->value ?? null;
    }

    /**
     * Verify a WhatsApp access token against Meta's Graph API.
     *
     * Calls GET /me to confirm the token is valid and belongs to a real account.
     *
     * @return array{valid: bool, error?: string, data?: array}
     */
    private function verifyMetaToken(string $accessToken): array
    {
        try {
            $response = Http::withToken($accessToken)
                ->timeout(30)
                ->get('https://graph.facebook.com/v22.0/me', [
                    'fields' => 'id,name',
                ]);

            if (!$response->successful()) {
                $body = $response->json();
                $error = $body['error']['message'] ?? 'Unknown error';
                return ['valid' => false, 'error' => $error];
            }

            return [
                'valid' => true,
                'data' => $response->json(),
            ];
        } catch (\Throwable $e) {
            return ['valid' => false, 'error' => $e->getMessage()];
        }
    }
}