<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Controller\UserController;

final class CapturingUserController extends UserController
{
    public ?string $redirectedTo = null;

    protected function redirect(string $path): void
    {
        $this->redirectedTo = $path;
        throw new RedirectCaptured();
    }
}
