<?php

declare(strict_types=1);

namespace Tests\Unit\Docker;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The suite runs in the app image, so only that image's installed versions can be judged here;
 * the web image is held by its Dockerfile alone. decision: images-hold-alpine-package-floors
 */
final class ImagePackageFloorsTest extends TestCase
{
    private const APP_DOCKERFILE = 'docker/app/Dockerfile';

    private const WEB_DOCKERFILE = 'docker/web/Dockerfile';

    private const APK_DATABASE = '/lib/apk/db/installed';

    /** @var array<string, string> package => first Alpine revision carrying the fix */
    private const APP_FLOORS = [
        'libxml2'     => '2.13.9-r5',
        'brotli-libs' => '1.2.1-r0',
        'curl'        => '8.23.0-r0',
        'libcurl'     => '8.23.0-r0',
        'busybox'     => '1.37.0-r35',
    ];

    /** @var array<string, string> package => first Alpine revision carrying the fix */
    private const WEB_FLOORS = [
        'libxml2'     => '2.13.9-r5',
        'brotli-libs' => '1.2.1-r0',
        'curl'        => '8.23.0-r0',
        'libcurl'     => '8.23.0-r0',
        'busybox'     => '1.37.0-r35',
        'zlib'        => '1.4-r0',
    ];

    /** @return array<string, array{string, array<string, string>}> */
    public static function dockerfiles(): array
    {
        return [
            'app' => [self::APP_DOCKERFILE, self::APP_FLOORS],
            'web' => [self::WEB_DOCKERFILE, self::WEB_FLOORS],
        ];
    }

    public function test_every_floored_package_in_the_app_image_is_at_or_above_its_floor(): void
    {
        self::assertFileIsReadable(self::APK_DATABASE, 'No apk database: run this suite in the app image.');
        self::assertNotEmpty(self::APP_FLOORS, 'The list of floors is empty, so nothing would be checked.');

        $installed = (string) file_get_contents(self::APK_DATABASE);

        foreach (self::APP_FLOORS as $package => $floor) {
            $version = $this->installedVersion($installed, $package);

            self::assertContains(
                $this->apkCompare($version, $floor),
                ['=', '>'],
                "The app image ships {$package} {$version}, below {$floor}, so the advisories fixed there are live. Rebuild it from ".self::APP_DOCKERFILE.'.',
            );
        }
    }

    /** @param array<string, string> $floors */
    #[DataProvider('dockerfiles')]
    public function test_the_dockerfile_holds_exactly_the_listed_floors_quoted(string $path, array $floors): void
    {
        $dockerfile = implode("\n", $this->linesWithoutComments($path));

        self::assertSame(
            substr_count($dockerfile, '>='),
            preg_match_all("/'[a-z0-9][\\w.+-]*>=[^'\\s]+'/", $dockerfile),
            "{$path} holds an unquoted floor. The shell reads its `>` as a redirect, so apk never sees the version.",
        );

        foreach ($floors as $package => $floor) {
            self::assertStringContainsString("'{$package}>={$floor}'", $dockerfile, "{$path} does not hold {$package}'s floor from the list here.");
        }

        self::assertSame(count($floors), substr_count($dockerfile, '>='), "{$path} holds a floor that the list here does not.");
    }

    public function test_the_web_dockerfile_is_one_digest_pinned_from_and_one_apk_add(): void
    {
        $instructions = $this->linesWithoutComments(self::WEB_DOCKERFILE);

        self::assertCount(2, $instructions, self::WEB_DOCKERFILE.' is one FROM and one `apk add` of the floors, and nothing else.');
        self::assertMatchesRegularExpression(
            '/^FROM\s+\S+@sha256:[0-9a-f]{64}$/',
            $instructions[0],
            self::WEB_DOCKERFILE.'\'s FROM is not pinned by digest.',
        );
        self::assertMatchesRegularExpression(
            "/^RUN apk add --no-cache( '[^'\\s]+>=[^'\\s]+')+$/",
            $instructions[1],
            self::WEB_DOCKERFILE.'\'s second instruction is not one `apk add` of quoted floors only.',
        );
    }

    public function test_the_web_service_runs_the_image_built_from_its_dockerfile(): void
    {
        $compose = implode("\n", $this->linesWithoutComments('docker-compose.yml'))."\n";

        if (preg_match('/^  web:\n((?: {4}.*\n)+)/m', $compose, $web) !== 1) {
            self::fail('docker-compose.yml has no `web:` service that this test can read.');
        }

        self::assertMatchesRegularExpression('/^    build:(?:\n      context:)? \.\/docker\/web$/m', $web[1], 'web is not built from '.self::WEB_DOCKERFILE.', so its floors reach no container.');
        self::assertMatchesRegularExpression('/^    image: circa\/web:latest$/m', $web[1], 'web does not run the image that its own build makes.');
    }

    public function test_the_floors_did_not_bring_unzip_back_into_the_app_image(): void
    {
        self::assertFileIsReadable(self::APK_DATABASE, 'No apk database: run this suite in the app image.');

        self::assertFileDoesNotExist('/usr/bin/unzip', 'busybox brought unzip back: the floors belong before the line that removes it.');
    }

    /** @return list<string> */
    private function linesWithoutComments(string $path): array
    {
        $file = dirname(__DIR__, 3).'/'.$path;

        self::assertFileIsReadable($file);

        return array_values(array_filter(
            explode("\n", (string) file_get_contents($file)),
            static fn (string $line): bool => trim($line) !== '' && ! str_starts_with(ltrim($line), '#'),
        ));
    }

    private function installedVersion(string $installed, string $package): string
    {
        if (preg_match('/^P:'.preg_quote($package, '/').'\nV:(\S+)$/m', $installed, $found) !== 1) {
            self::fail("{$package} is not installed in the app image.");
        }

        return $found[1];
    }

    private function apkCompare(string $left, string $right): string
    {
        $process = proc_open(['apk', 'version', '-t', $left, $right], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        self::assertIsResource($process, 'apk could not be started.');

        $answer = trim((string) stream_get_contents($pipes[1]));
        $errors = trim((string) stream_get_contents($pipes[2]));
        $exit = proc_close($process);

        self::assertSame(0, $exit, "apk version -t {$left} {$right} failed: {$errors}");

        return $answer;
    }
}
