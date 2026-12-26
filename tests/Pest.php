<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Legacy model autoloading workaround
// require_once __DIR__ . '/../app/Models/RecentlyRead.php';
require_once __DIR__.'/../app/Models/Reminder.php';

/*
 |--------------------------------------------------------------------------
 | Test Case
 |--------------------------------------------------------------------------
 |
 | The closure you provide to your test functions is always bound to a specific PHPUnit test
 | case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
 | need to change it using the "pest()" function to bind a different classes or traits.
 |
 */

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit/Services', 'Unit/Models', 'Unit/Jobs', 'Unit/Security');

pest()->beforeEach(function () {
    // CE tests under Feature/Ce exercise EnsureAllowedCeEmail fail-closed behaviour
    // and opt users in explicitly via allowCeUser(). Legacy feature tests create
    // random User::factory() emails without CE config, so register those factory
    // users while keeping allowed_emails and owner_email consistent.
    if (str_starts_with(get_class($this), 'P\\Tests\\Feature\\Ce\\')) {
        return;
    }

    User::created(function (User $user): void {
        if (isset($user->email)) {
            $email = mb_strtolower(trim((string) $user->email));
            $allowed = config('neuplace.ce.allowed_emails', []);

            if ($email !== '' && ! in_array($email, $allowed, true)) {
                $allowed[] = $email;
                config([
                    'neuplace.ce.allowed_emails' => $allowed,
                    'neuplace.ce.owner_email' => $allowed[0],
                ]);
            }
        }
    });
})->in('Feature');

/*
 |--------------------------------------------------------------------------
 | Expectations
 |--------------------------------------------------------------------------
 |
 | When you're writing tests, you often need to check that values meet certain conditions. The
 | "expect()" function gives you access to a set of "expectations" methods that you can use
 | to assert different things. Of course, you may extend the Expectation API at any time.
 |
 */

/*
 |--------------------------------------------------------------------------
 | Functions
 |--------------------------------------------------------------------------
 |
 | While Pest is very powerful out-of-the-box, you may have some testing code specific to your
 | project that you don't want to repeat in every file. Here you can also expose helpers as
 | global functions to help you to reduce the number of lines of code in your test files.
 |
 */

function allowCeUser(User|string ...$users): void
{
    $emails = array_values(array_unique(array_filter(array_map(
        fn (User|string $user): string => mb_strtolower(trim($user instanceof User ? (string) $user->email : $user)),
        $users,
    ), fn (string $email): bool => $email !== '')));

    config([
        'neuplace.ce.allowed_emails' => $emails,
        'neuplace.ce.owner_email' => $emails[0] ?? null,
    ]);
}
