<?php

namespace App\Console\Commands;

use App\Models\GoogleToken;
use App\Services\Encryption\GoogleTokenEncrypter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GoogleRotateKeys extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'google:rotate-keys {--dry-run : Only simulate the rotation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate refresh tokens from APP_KEY encryption to isolated Google token encryption';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $tokens = GoogleToken::all();

        if ($tokens->isEmpty()) {
            $this->info('No Google tokens found to rotate.');

            return 0;
        }

        $this->info("Found {$tokens->count()} tokens to rotate.");

        $dryRun = $this->option('dry-run');
        if ($dryRun) {
            $this->warn('DRY RUN: No actual changes will be saved to the database.');
        }

        $successCount = 0;
        $failCount = 0;

        $encrypter = app(GoogleTokenEncrypter::class);

        foreach ($tokens as $token) {
            try {
                // Get raw value without mutator (since we changed the model, the mutator now uses the NEW encrypter)
                // We need the OLD value from DB to decrypt it with APP_KEY
                $attributes = $token->getAttributes();
                $oldEncryptedValue = $attributes['refresh_token'] ?? null;

                if (empty($oldEncryptedValue)) {
                    continue;
                }

                // 1. Decrypt using OLD method (Crypt uses APP_KEY)
                // We handle the case where legacy tokens might have been stored as plain text
                try {
                    $decryptedValue = Crypt::decrypt($oldEncryptedValue);
                    $this->line("Token for user {$token->user_id}: Decrypted from APP_KEY.");
                } catch (\Exception $e) {
                    // If decryption fails, it's likely already plain text (which was the case for refresh_tokens)
                    $decryptedValue = $oldEncryptedValue;
                    $this->line("Token for user {$token->user_id}: Using raw value (plain text legacy).");
                }

                if ($dryRun) {
                    $this->line("Token for user {$token->user_id}: Decrypt successful.");
                    $successCount++;

                    continue;
                }

                // 2. Re-encrypt using NEW isolated encrypter
                // mutator set handles this if we just set the property correctly
                // but to be absolutely sure we skip any intermediate logic:
                $newEncryptedValue = $encrypter->encrypt($decryptedValue);

                DB::table('google_tokens')
                    ->where('id', $token->id)
                    ->update([
                        'refresh_token' => $newEncryptedValue,
                    ]);

                $successCount++;
            } catch (\Exception $e) {
                $this->error("Failed to rotate token for user {$token->user_id}: ".$e->getMessage());
                Log::error("Google token rotation failed for user {$token->user_id}", ['error' => $e->getMessage()]);
                $failCount++;
            }
        }

        $this->info("Rotation finished. Success: {$successCount}, Failed: {$failCount}");

        return $failCount > 0 ? 1 : 0;
    }
}
