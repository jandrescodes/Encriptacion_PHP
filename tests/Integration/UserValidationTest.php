<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CapturingUserController;
use Tests\Support\RedirectCaptured;
use Tests\TestCase;

final class UserValidationTest extends TestCase
{
    private const VALID = [
        'first_name' => 'Ana',
        'last_name'  => 'Rojas',
        'email'      => 'ana@example.com',
        'username'   => 'ana',
        'password'   => 'secret123',
    ];

    protected function tearDown(): void
    {
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    private function submit(string $action, array $fields, int $actorId = 999): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SESSION['user_id']       = $actorId;
        $_SESSION['csrf_token']    = 'tok';
        $_POST = array_merge(self::VALID, $fields, ['_csrf' => 'tok']);

        try {
            $controller = new CapturingUserController(self::$db);
            if ($action === 'create') {
                $_POST['add_user'] = '';
                $controller->create();
            } else {
                $_POST['update_user'] = '';
                $controller->edit();
            }
        } catch (RedirectCaptured) {
        }
    }

    public static function invalidFields(): array
    {
        return [
            'first name en blanco' => [['first_name' => '   ']],
            'last name vacío'      => [['last_name' => '']],
            'username vacío'       => [['username' => '']],
            'email mal formado'    => [['email' => 'no-es-un-email']],
        ];
    }

    #[Test]
    #[DataProvider('invalidFields')]
    public function admin_create_rejects_invalid_fields(array $fields): void
    {
        $this->submit('create', $fields);

        $this->assertSame('error', $_SESSION['icon']);
        $this->assertSame(0, (int) self::$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]);
    }

    #[Test]
    public function admin_create_requires_a_password(): void
    {
        $this->submit('create', ['password' => '']);

        $this->assertSame('Password is required', $_SESSION['message']);
        $this->assertSame(0, (int) self::$db->query('SELECT COUNT(*) FROM users')->fetch_row()[0]);
    }

    #[Test]
    #[DataProvider('invalidFields')]
    public function admin_edit_rejects_invalid_fields(array $fields): void
    {
        $user = $this->createUser();

        $this->submit('edit', $fields + ['id' => $user['id']]);

        $this->assertSame('error', $_SESSION['icon']);
        $this->assertSame('testuser', self::$db->query('SELECT username FROM users')->fetch_row()[0]);
    }

    #[Test]
    public function admin_edit_keeps_the_password_when_left_blank(): void
    {
        $admin = $this->createUser(['username' => 'boss', 'email' => 'boss@example.com', 'is_admin' => 1]);
        $user  = $this->createUser();

        $this->submit('edit', ['id' => $user['id'], 'password' => ''], $admin['id']);

        $this->assertSame('success', $_SESSION['icon']);
        $hash = self::$db->query("SELECT password FROM users WHERE id = {$user['id']}")->fetch_row()[0];
        $this->assertSame($user['password_hash'], $hash);
    }
}
