<?php

namespace Dong\FreeEmailAuth\Tests\Feature;

use Dong\FreeEmailAuth\Support\CompatibilityCheck;
use Dong\FreeEmailAuth\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;

class CompatibilityCheckTest extends TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/fea-compat-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->dir);

        parent::tearDown();
    }

    protected function project(string $laravel = 'v11.40.0', array $files = [], array $packages = []): void
    {
        file_put_contents($this->dir.'/artisan', '<?php');
        file_put_contents($this->dir.'/composer.json', json_encode(['require' => ['laravel/framework' => '^11.0']]));

        $locked = [['name' => 'laravel/framework', 'version' => $laravel]];
        foreach ($packages as $name) {
            $locked[] = ['name' => $name, 'version' => '1.0.0'];
        }
        file_put_contents($this->dir.'/composer.lock', json_encode(['packages' => $locked]));

        @mkdir($this->dir.'/config');
        file_put_contents($this->dir.'/config/auth.php', "<?php return ['guards' => ['web' => ['driver' => 'session']]];");

        foreach ($files as $path => $contents) {
            @mkdir(dirname($this->dir.'/'.$path), 0777, true);
            file_put_contents($this->dir.'/'.$path, $contents);
        }
    }

    public function test_a_folder_that_is_not_laravel_is_not_compatible(): void
    {
        file_put_contents($this->dir.'/index.php', '<?php echo 1;');

        $r = CompatibilityCheck::run($this->dir);

        $this->assertFalse($r['compatible']);
        $this->assertStringContainsString('not a Laravel project', $r['blockers'][0]);
    }

    public function test_an_unsupported_laravel_version_is_not_compatible(): void
    {
        $this->project('v9.52.0', ['app/Http/Controllers/LoginController.php' => '<?php Auth::attempt($c);']);

        $r = CompatibilityCheck::run($this->dir);

        $this->assertFalse($r['compatible']);
        $this->assertStringContainsString('Laravel 9.52.0 is not supported', implode(' ', $r['blockers']));
    }

    public function test_php_version_is_checked_against_the_laravel_version(): void
    {
        $this->project('v12.10.0', ['app/Http/Requests/Auth/LoginRequest.php' => '<?php class LoginRequest {}']);

        $r = CompatibilityCheck::run($this->dir);

        $this->assertSame(PHP_VERSION_ID >= 80200, $r['compatible']);
    }

    public function test_an_app_without_laravel_auth_login_is_not_compatible(): void
    {
        $this->project('v11.40.0', ['app/Http/Controllers/ApiController.php' => '<?php return JWT::encode($x);']);

        $r = CompatibilityCheck::run($this->dir);

        $this->assertFalse($r['compatible']);
        $this->assertStringContainsString('No login code', implode(' ', $r['blockers']));
    }

    public function test_breeze_app_is_compatible(): void
    {
        $this->project('v10.48.0', ['app/Http/Requests/Auth/LoginRequest.php' => '<?php class LoginRequest {}']);

        $r = CompatibilityCheck::run($this->dir);

        $this->assertTrue($r['compatible'], implode("\n", $r['blockers']));
        $this->assertSame(['Laravel Breeze'], $r['login']);
    }

    public function test_custom_login_with_api_tokens_is_compatible_with_a_note(): void
    {
        $this->project('v10.48.0', [
            'app/Http/Controllers/AuthController.php' => '<?php if (auth()->attempt($c)) { $user->createToken("x"); }',
        ], ['laravel/socialite']);

        $r = CompatibilityCheck::run($this->dir);

        $this->assertTrue($r['compatible']);
        $this->assertCount(2, $r['notes']);
    }

    public function test_the_standalone_script_changes_nothing_and_reports_the_result(): void
    {
        $this->project('v9.0.0');
        $before = $this->snapshot();

        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__, 2).'/bin/free-email-auth-check.php').' '.escapeshellarg($this->dir), $output, $code);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('RESULT: NOT COMPATIBLE', implode("\n", $output));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_doctor_fails_on_an_incompatible_app(): void
    {
        config(['free-email-auth.guards' => ['api'], 'auth.guards.api' => ['driver' => 'token', 'provider' => 'users']]);

        $this->artisan('free-email-auth:doctor')
            ->expectsOutputToContain('NOT COMPATIBLE')
            ->assertFailed();
    }

    protected function snapshot(): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[$file->getPathname()] = md5_file($file->getPathname());
        }
        ksort($files);

        return $files;
    }
}
