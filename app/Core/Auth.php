<?php

declare(strict_types=1);

namespace App\Core;

use App\Model\LoginAttempt;
use App\Model\User;
use App\Model\UserSession;
use App\Service\RememberCookie;
use App\Service\SessionIssuer;

class Auth
{
    private User         $userModel;
    private LoginAttempt $attempts;

    public function __construct(private \mysqli $connection)
    {
        $this->userModel = new User($connection);
        $this->attempts  = new LoginAttempt($connection);
    }

    public function lockoutEnabled(): bool
    {
        return filter_var(env('LOGIN_LOCKOUT_ENABLED', true), FILTER_VALIDATE_BOOLEAN);
    }

    private function maxAttempts(): int
    {
        return (int) env('LOGIN_MAX_ATTEMPTS', 5);
    }

    private function lockMinutes(): int
    {
        return (int) env('LOGIN_LOCKOUT_MINUTES', 15);
    }

    public function lockedSecondsRemaining(string $identifier): int
    {
        if (!$this->lockoutEnabled()) {
            return 0;
        }
        return $this->attempts->lockedSecondsRemaining($identifier);
    }

    public function userExists(string $identifier): bool
    {
        return $this->userModel->getByUsername($identifier) !== null;
    }

    public function registerFailedAttempt(string $identifier): void
    {
        if ($this->lockoutEnabled()) {
            $this->attempts->registerFailure($identifier, $this->maxAttempts(), $this->lockMinutes());
        }
    }

    public function clearFailedAttempts(string $identifier): void
    {
        $this->attempts->clear($identifier);
    }

    public function passwordLoginErrorMessage(string $username): ?string
    {
        $user = $this->userModel->getByUsername($username);

        return $user ? User::rejectPasswordLogin($user) : null;
    }

    public function verifyCredentials(string $username, string $password): ?array
    {
        $user = $this->userModel->getByUsername($username);

        if (!$user || User::rejectPasswordLogin($user) !== null || !password_verify($password, $user['password'])) {
            return null;
        }

        return $user;
    }

    public function issueRememberToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->userModel->setRememberToken($userId, $this->hashToken($token), $this->rememberTtl());
        return $token;
    }

    public function consumeRememberToken(string $rawToken): ?array
    {
        return $this->userModel->getByRememberToken($this->hashToken($rawToken)) ?: null;
    }

    public function clearRememberToken(int $userId): void
    {
        $this->userModel->clearRememberToken($userId);
    }

    public function createPasswordResetToken(string $email): ?string
    {
        $user = $this->userModel->getByEmail($email);

        // Una cuenta que solo usa Google no tiene contraseña que restablecer.
        if (!$user || !User::hasPassword($user)) {
            return null;
        }

        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $stmt = $this->connection->prepare(
            "INSERT INTO password_resets (email, token, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
        );
        $stmt->bind_param("ss", $email, $tokenHash);
        $stmt->execute();
        $stmt->close();

        return $token;
    }

    public function consumeResetToken(string $token, string $newPassword): ?string
    {
        $this->connection->begin_transaction();

        try {
            $email = $this->redeemResetToken(hash('sha256', $token), $newPassword);
            $email === null ? $this->connection->rollback() : $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollback();
            throw $e;
        }

        return $email;
    }

    private function redeemResetToken(string $tokenHash, string $newPassword): ?string
    {
        // Reclamar primero: el bloqueo de fila impide que dos peticiones usen el mismo token.
        $stmt = $this->connection->prepare(
            "UPDATE password_resets SET used = 1
             WHERE token = ? AND used = 0 AND expires_at > NOW()"
        );
        $stmt->bind_param("s", $tokenHash);
        $stmt->execute();
        $claimed = $stmt->affected_rows > 0;
        $stmt->close();

        if (!$claimed) {
            return null;
        }

        $stmt = $this->connection->prepare("SELECT email FROM password_resets WHERE token = ? LIMIT 1");
        $stmt->bind_param("s", $tokenHash);
        $stmt->execute();
        $reset = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $user = $this->userModel->getByEmail($reset['email']);

        if ($user === null || !User::hasPassword($user)) {
            return null;
        }

        $this->userModel->updatePassword($reset['email'], $newPassword);

        // Quien restablece puede haber perdido el control de la cuenta: no sobrevive ningún acceso abierto.
        // Ningún hash es la cadena vacía, así que se borran todas las sesiones.
        (new UserSession($this->connection))->revokeAllExcept((int) $user['id'], '');
        $this->userModel->clearRememberToken((int) $user['id']);

        // Clear lockout for both email and username (either could have been used at login).
        $this->clearFailedAttempts($reset['email']);
        $this->clearFailedAttempts($user['username']);

        return $reset['email'];
    }

    public function restoreFromCookie(): void
    {
        if (!empty($_SESSION['user_id'])) {
            return;
        }

        $enabled = filter_var(env('REMEMBER_ME_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
        if (!$enabled || empty($_COOKIE[RememberCookie::NAME])) {
            return;
        }

        $user = $this->consumeRememberToken($_COOKIE[RememberCookie::NAME]);

        if (!$user) {
            RememberCookie::clear();
            return;
        }

        (new SessionIssuer($this->connection))->issue($user, viaRemember: true);
    }

    public function rememberTtl(): int
    {
        return (int) env('REMEMBER_ME_TTL', 2592000);
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
