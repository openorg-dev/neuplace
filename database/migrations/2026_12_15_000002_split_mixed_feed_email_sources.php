<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $mixedSources = DB::table('sources')
            ->where('source_type', '!=', 'email')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('extracted_emails')
                    ->whereColumn('extracted_emails.source_id', 'sources.id')
                    ->where('extracted_emails.source_type', 'email');
            })
            ->get(['id', 'source_name']);

        if ($mixedSources->isEmpty()) {
            return;
        }

        $now = now();

        foreach ($mixedSources as $feedSource) {
            DB::transaction(function () use ($feedSource, $now) {
                $items = DB::table('extracted_emails')
                    ->where('source_id', $feedSource->id)
                    ->where('source_type', 'email')
                    ->orderBy('id')
                    ->get(['id', 'user_id', 'sender_name', 'deleted_at']);

                // Group items by sanitized sender_name (case-insensitive to match MySQL collation).
                $groups = [];
                foreach ($items as $item) {
                    $resolvedName = $this->sanitizeSenderName($item->sender_name, $feedSource->source_name);
                    $key = mb_strtolower($resolvedName, 'UTF-8');

                    if (! isset($groups[$key])) {
                        $groups[$key] = [
                            'name' => $resolvedName,
                            'item_ids' => [],
                            'live_user_ids' => [],
                        ];
                    }

                    $groups[$key]['item_ids'][] = $item->id;
                    if ($item->deleted_at === null) {
                        $groups[$key]['live_user_ids'][$item->user_id] = true;
                    }
                }

                foreach ($groups as $lowerName => $group) {
                    $sourceName = $group['name'];

                    $emailSourceId = DB::table('sources')
                        ->where('source_type', 'email')
                        ->whereRaw('LOWER(source_name) = ?', [$lowerName])
                        ->value('id');

                    if (! $emailSourceId) {
                        // Str::slug can grow a name ("@" → "at"); keep it within the 255-character column.
                        $baseSlug = rtrim(Str::substr(Str::slug($sourceName), 0, 255), '-');
                        $slug = $baseSlug;

                        if ($slug === '' || DB::table('sources')->where('slug', $slug)->exists()) {
                            $suffix = strtolower(Str::random(6));
                            // Leave room for the suffix within the 255-character column.
                            $baseSlug = rtrim(Str::substr($baseSlug, 0, 248), '-');
                            $slug = $baseSlug !== '' ? "{$baseSlug}-{$suffix}" : $suffix;
                        }

                        $emailSourceId = DB::table('sources')->insertGetId([
                            'source_type' => 'email',
                            'origin' => 'manual',
                            'source_name' => $sourceName,
                            'slug' => $slug,
                            'status_meta' => 'pending',
                            'status_tagging' => 'pending',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    foreach (array_keys($group['live_user_ids']) as $userId) {
                        $channelSetting = DB::table('user_source_settings')
                            ->where('user_id', $userId)
                            ->where('source_id', $feedSource->id)
                            ->first(['status', 'deleted_at']);

                        if ($channelSetting !== null && $channelSetting->deleted_at !== null) {
                            continue;
                        }

                        $hasEmailSetting = DB::table('user_source_settings')
                            ->where('user_id', $userId)
                            ->where('source_id', $emailSourceId)
                            ->exists();

                        if ($hasEmailSetting) {
                            continue;
                        }

                        $status = ($channelSetting !== null && $channelSetting->status === 'disabled')
                            ? 'disabled'
                            : 'active';

                        DB::table('user_source_settings')->insert([
                            'user_id' => $userId,
                            'source_id' => $emailSourceId,
                            'custom_name' => $sourceName,
                            'status' => $status,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    foreach (array_chunk($group['item_ids'], 500) as $chunk) {
                        DB::table('extracted_emails')
                            ->whereIn('id', $chunk)
                            ->update(['source_id' => $emailSourceId]);
                    }
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way data split; schema down() enforces the duplicate-name check.
    }

    private function sanitizeSenderName(?string $name, string $fallback): string
    {
        if ($name === null || $name === '') {
            return $fallback;
        }

        $sanitized = preg_replace('/[^\p{L}\p{N}\s\-_\.@]/u', '', $name) ?? '';
        $sanitized = preg_replace('/\s+/', ' ', $sanitized) ?? '';
        $sanitized = trim($sanitized);

        return $sanitized !== '' ? $sanitized : $fallback;
    }
};
