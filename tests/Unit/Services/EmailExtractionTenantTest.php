<?php

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;

it('creates separate email records for same message_id but different users', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    $source = Source::factory()->create(['source_type' => 'email']);

    $sharedMessageId = 'shared-msg-id-12345';

    ExtractedEmail::forceCreate([
        'user_id' => $user1->id,
        'message_id' => $sharedMessageId,
        'source_type' => 'email',
        'source_id' => $source->id,
        'sender_name' => 'Sender',
        'sender_email' => 'sender@test.com',
        'subject' => 'Test',
        'status' => 'done',
    ]);

    ExtractedEmail::forceCreate([
        'user_id' => $user2->id,
        'message_id' => $sharedMessageId,
        'source_type' => 'email',
        'source_id' => $source->id,
        'sender_name' => 'Sender',
        'sender_email' => 'sender@test.com',
        'subject' => 'Test',
        'status' => 'done',
    ]);

    expect(ExtractedEmail::where('message_id', $sharedMessageId)->count())->toBe(2)
        ->and(ExtractedEmail::where('user_id', $user1->id)->where('message_id', $sharedMessageId)->exists())->toBeTrue()
        ->and(ExtractedEmail::where('user_id', $user2->id)->where('message_id', $sharedMessageId)->exists())->toBeTrue();
});

it('does not return another users email when querying with user scope', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    $source = Source::factory()->create(['source_type' => 'email']);

    $messageId = 'unique-msg-id-67890';

    ExtractedEmail::forceCreate([
        'user_id' => $user1->id,
        'message_id' => $messageId,
        'source_type' => 'email',
        'source_id' => $source->id,
        'sender_name' => 'User1 Sender',
        'sender_email' => 'u1@test.com',
        'subject' => 'User1 Email',
        'status' => 'done',
    ]);

    $result = ExtractedEmail::withTrashed()
        ->where('message_id', $messageId)
        ->where('user_id', $user2->id)
        ->first();

    expect($result)->toBeNull();

    $result = ExtractedEmail::withTrashed()
        ->where('message_id', $messageId)
        ->where('user_id', $user1->id)
        ->first();

    expect($result)->not->toBeNull()
        ->and($result->sender_name)->toBe('User1 Sender');
});

it('does not cross-contaminate soft deleted records between users', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    $source = Source::factory()->create(['source_type' => 'email']);
    $messageId = 'soft-del-msg-99';

    $email = ExtractedEmail::forceCreate([
        'user_id' => $user1->id,
        'message_id' => $messageId,
        'source_type' => 'email',
        'source_id' => $source->id,
        'sender_name' => 'Sender',
        'sender_email' => 's@t.com',
        'subject' => 'Test',
        'status' => 'done',
    ]);
    $email->delete(); // Soft delete

    $email2 = ExtractedEmail::forceCreate([
        'user_id' => $user2->id,
        'message_id' => $messageId,
        'source_type' => 'email',
        'source_id' => $source->id,
        'sender_name' => 'Sender2',
        'sender_email' => 's2@t.com',
        'subject' => 'Test2',
        'status' => 'done',
    ]);

    expect($email2)->not->toBeNull()
        ->and($email2->user_id)->toBe($user2->id);
});
