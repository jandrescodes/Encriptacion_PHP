<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config\Database;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

// database.php conecta al cargarse y termina el proceso si falla: cada caso corre aislado.
final class DatabaseConnectionTest extends TestCase
{
    #[Test]
    public function a_failed_connection_answers_503_with_the_error_page(): void
    {
        $script = <<<'PHP'
            require getcwd() . '/vendor/autoload.php';
            register_shutdown_function(fn () => print('STATUS=' . http_response_code()));
            require getcwd() . '/app/Config/database.php';
            PHP;

        $env = array_merge(getenv(), [
            'DB_HOST'     => (string) env('DB_HOST'),
            'DB_USERNAME' => 'encphp_no_such_user',
            'DB_PASSWORD' => 'wrong',
            'DB_DATABASE' => 'login_test',
            'APP_URL'     => APP_URL,
        ]);
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=0', '-r', $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2),
            $env
        );
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($process);

        $this->assertStringContainsString('Server Error', $output);
        $this->assertStringContainsString('STATUS=503', $output);
        $this->assertStringNotContainsString('mysqli_sql_exception', $output);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function the_application_connection_uses_utf8mb4(): void
    {
        require_once __DIR__ . '/../../app/Config/database.php';

        $this->assertSame('utf8mb4', Database::getConnection()->character_set_name());
    }
}
