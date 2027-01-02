<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Model\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CapturingAuthController;
use Tests\Support\CapturingProfileController;
use Tests\Support\RedirectCaptured;
use Tests\TestCase;

final class PasswordSecurityTest extends TestCase
{
    private Auth $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auth = new Auth(self::$db);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    private function hybridUser(): array
    {
        $user = $this->createUser(['email' => 'hybrid@example.com', 'password' => 'oldpassword']);
        (new User(self::$db))->linkOAuthProvider($user['id'], User::OAUTH_PROVIDER_GOOGLE, 'sub-hybrid');

        return $user;
    }

    private function googleOnlyUser(): int
    {
        return (new User(self::$db))->createFromOAuth([
            'first_name'     => 'Jane',
            'last_name'      => 'Doe',
            'email'          => 'google.only@example.com',
            'username'       => 'googleonly',
            'oauth_provider' => User::OAUTH_PROVIDER_GOOGLE,
            'oauth_id'       => 'sub-only',
        ]);
    }

    private function column(string $column, int $userId): ?string
    {
        return self::$db->query("SELECT {$column} FROM users WHERE id = {$userId}")->fetch_row()[0];
    }

    private function sessionCount(int $userId): int
    {
        return (int) self::$db->query("SELECT COUNT(*) FROM user_sessions WHERE user_id = {$userId}")->fetch_row()[0];
    }

    private function changePassword(int $userId, string $current, string $new): void
    {
        $_SESSION['user_id']    = $userId;
        $_SESSION['csrf_token'] = 'tok';
        $_POST = [
            'change_password'  => '',
            '_csrf'            => 'tok',
            'current_password' => $current,
            'new_password'     => $new,
            'confirm_password' => $new,
        ];

        try {
            (new CapturingProfileController(self::$db))->changePassword();
        } catch (RedirectCaptured) {
        }
    }

    #[Test]
    public function a_hybrid_account_must_give_its_current_password(): void
    {
        $user = $this->hybridUser();

        $this->changePassword($user['id'], 'wrong-password', 'brandnewpass');

        $this->assertSame('Current password is incorrect', $_SESSION['message']);
        $this->assertTrue(password_verify('oldpassword', (string) $this->column('password', $user['id'])));
    }

    #[Test]
    public function a_google_only_account_sets_a_password_without_a_current_one(): void
    {
        $id = $this->googleOnlyUser();

        $this->changePassword($id, '', 'brandnewpass');

        $this->assertTrue(password_verify('brandnewpass', (string) $this->column('password', $id)));
    }

    #[Test]
    public function a_hybrid_account_can_reset_its_password(): void
    {
        $user  = $this->hybridUser();
        $token = $this->auth->createPasswordResetToken('hybrid@example.com');

        $this->assertNotNull($token);
        $this->assertSame('hybrid@example.com', $this->auth->consumeResetToken($token, 'brandnewpass'));
        $this->assertTrue(password_verify('brandnewpass', (string) $this->column('password', $user['id'])));
    }

    #[Test]
    public function a_google_only_account_gets_no_reset_token(): void
    {
        $this->googleOnlyUser();

        $this->assertNull($this->auth->createPasswordResetToken('google.only@example.com'));
    }

    #[Test]
    public function forgot_password_answers_the_same_for_google_and_unknown_emails(): void
    {
        $this->googleOnlyUser();
        $responses = [];

        foreach (['google.only@example.com', 'nobody@example.com'] as $email) {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SESSION = ['csrf_token' => 'tok'];
            $_POST    = ['btnrecuperar' => '', '_csrf' => 'tok', 'email' => $email];
            try {
                (new CapturingAuthController(self::$db))->forgotPassword();
            } catch (RedirectCaptured) {
            }
            $responses[] = [$_SESSION['message'], $_SESSION['icon']];
        }

        $this->assertSame($responses[1], $responses[0]);
        $this->assertSame(0, (int) self::$db->query('SELECT COUNT(*) FROM password_resets')->fetch_row()[0]);
    }

    #[Test]
    public function a_reset_closes_every_session_and_the_remember_token(): void
    {
        $user  = $this->createUser();
        $other = $this->createUser(['email' => 'other@example.com', 'username' => 'other']);
        $this->createSession($user['id']);
        $this->createSession($user['id']);
        $this->createSession($other['id']);
        $this->auth->issueRememberToken($user['id']);
        $token = (string) $this->auth->createPasswordResetToken('test@example.com');

        $this->auth->consumeResetToken($token, 'brandnewpass');

        $this->assertSame(0, $this->sessionCount($user['id']));
        $this->assertSame(1, $this->sessionCount($other['id']));
        $this->assertNull($this->column('remember_token', $user['id']));
    }

    #[Test]
    public function a_profile_change_keeps_only_the_current_session(): void
    {
        $user    = $this->createUser();
        $current = $this->createSession($user['id']);
        $this->createSession($user['id']);
        $this->auth->issueRememberToken($user['id']);
        $_SESSION['session_token'] = $current['raw_token'];

        $this->changePassword($user['id'], 'secret123', 'brandnewpass');

        $this->assertSame(1, $this->sessionCount($user['id']));
        $row = self::$db->query('SELECT token_hash FROM user_sessions')->fetch_row();
        $this->assertSame($current['token_hash'], $row[0]);
        $this->assertNull($this->column('remember_token', $user['id']));
    }

    #[Test]
    public function a_token_claimed_by_a_concurrent_request_does_not_change_the_password(): void
    {
        $user  = $this->createUser();
        $token = (string) $this->auth->createPasswordResetToken('test@example.com');
        $hash  = hash('sha256', $token);

        // Segunda conexión: otra petición que ya reclamó el token y aún no hizo commit.
        $rival = new \mysqli(env('DB_HOST'), env('DB_USERNAME'), (string) env('DB_PASSWORD', ''), env('DB_DATABASE'));
        $rival->begin_transaction();
        $rival->query("UPDATE password_resets SET used = 1 WHERE token = '{$hash}'");
        self::$db->query('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $this->auth->consumeResetToken($token, 'brandnewpass');
        } catch (\mysqli_sql_exception) {
            // Espera de bloqueo agotada: es el resultado esperado mientras el rival retiene la fila.
        } finally {
            $rival->rollback();
            $rival->close();
            self::$db->query('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }

        $this->assertTrue(password_verify('secret123', (string) $this->column('password', $user['id'])));
    }

    #[Test]
    public function expiry_dates_do_not_depend_on_the_php_timezone(): void
    {
        $user     = $this->createUser();
        $timezone = date_default_timezone_get();

        try {
            date_default_timezone_set('Etc/GMT+12');
            $this->auth->issueRememberToken($user['id']);
            $this->auth->createPasswordResetToken('test@example.com');
        } finally {
            date_default_timezone_set($timezone);
        }

        $remember = (int) self::$db->query('SELECT TIMESTAMPDIFF(SECOND, NOW(), remember_token_expires) FROM users')->fetch_row()[0];
        $reset    = (int) self::$db->query('SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) FROM password_resets')->fetch_row()[0];

        $this->assertEqualsWithDelta($this->auth->rememberTtl(), $remember, 5);
        $this->assertEqualsWithDelta(3600, $reset, 5);
    }
}
