<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\User;

// Reglas de los datos de usuario, comunes al CRUD de administración y al perfil.
final class UserValidator
{
    public function __construct(private User $users)
    {
    }

    /**
     * Devuelve el motivo del rechazo o null. La contraseña vacía significa "sin cambios" salvo que sea obligatoria.
     *
     * @param array<string, mixed> $data
     */
    public function validate(
        array $data,
        ?int $excludeId = null,
        bool $emailRequired = false,
        bool $passwordRequired = false
    ): ?string {
        foreach (['first_name', 'last_name', 'username'] as $field) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                return 'First name, last name and username are required';
            }
        }

        $email = (string) ($data['email'] ?? '');
        if (($emailRequired || $email !== '') && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'A valid email address is required';
        }

        $password = (string) ($data['password'] ?? '');
        if ($passwordRequired && $password === '') {
            return 'Password is required';
        }

        if ($password !== '' && ($policyError = PasswordPolicy::validate($password))) {
            return $policyError;
        }

        $byEmail = $this->users->getByEmail($email);
        if ($byEmail && (int) $byEmail['id'] !== $excludeId) {
            return 'Email is already registered';
        }

        $byUsername = $this->users->getByUsername((string) $data['username']);
        if ($byUsername && (int) $byUsername['id'] !== $excludeId) {
            return 'Username is already taken';
        }

        return null;
    }
}
