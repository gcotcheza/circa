<?php

declare(strict_types=1);

namespace Tests\Unit\Docker;

use PHPUnit\Framework\TestCase;

/** decision: redis-is-pinned-and-runs-as-its-own-user */
final class PinsAgreeTest extends TestCase
{
    private const APP_STACK = 'docker-compose.yml';

    private const TEST_STACK = 'docker-compose.ci.yml';

    public function test_both_stacks_run_one_exact_postgres(): void
    {
        $this->assertOneExactImage('postgres', '\d+\.\d+');
    }

    public function test_both_stacks_run_one_exact_redis(): void
    {
        $this->assertOneExactImage('redis', '\d+\.\d+\.\d+');
    }

    public function test_node_is_the_exact_version_nvmrc_names(): void
    {
        $version = trim($this->read('.nvmrc'));

        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/D', $version, 'Write the full node version in .nvmrc, such as 24.1.0.');

        foreach ([self::APP_STACK, self::TEST_STACK] as $compose) {
            foreach ($this->images('node', $compose) as $image) {
                self::assertSame("node:{$version}-alpine", $image, "Give {$compose} and .nvmrc the same node version.");
            }
        }
    }

    public function test_redis_never_runs_as_root(): void
    {
        foreach ([self::APP_STACK, self::TEST_STACK] as $compose) {
            self::assertStringContainsString("    user: '2999:2999'\n", $this->service('redis', $compose), "Set user: '2999:2999' on redis in {$compose}.");
        }
    }

    public function test_redis_waits_until_its_volume_is_handed_over(): void
    {
        self::assertStringContainsString(
            "    depends_on:\n      redis-data-owner:\n        condition: service_completed_successfully\n",
            $this->service('redis', self::APP_STACK),
            'Let redis wait for redis-data-owner to succeed: before that it cannot open files that root wrote.',
        );
    }

    public function test_the_root_one_shot_does_the_chown_and_nothing_else(): void
    {
        if (preg_match("/^      - '([\w.-]+):\/data'\n/m", $this->service('redis', self::APP_STACK), $volume) !== 1) {
            self::fail('Mount a named volume on /data in redis.');
        }

        if (preg_match('/^    image: .*\n/m', $this->service('redis', self::APP_STACK), $image) !== 1) {
            self::fail('Give redis a plain `image:` line.');
        }

        self::assertSame(
            $image[0].<<<YAML
                restart: 'no'
                user: '0:0'
                security_opt: ['no-new-privileges:true']
                command: ['chown', '-R', '2999:2999', '/data']
                volumes:
                  - '{$volume[1]}:/data'

            YAML,
            $this->service('redis-data-owner', self::APP_STACK),
            'redis-data-owner runs as root: give it the image and volume of redis and the chown, and no port or other mount.',
        );
    }

    private function assertOneExactImage(string $name, string $version): void
    {
        $images = [...$this->images($name, self::APP_STACK), ...$this->images($name, self::TEST_STACK)];

        foreach ($images as $image) {
            self::assertMatchesRegularExpression(
                "/^{$name}:{$version}-alpine@sha256:[0-9a-f]{64}$/D",
                $image,
                "Write the exact {$name} version and its digest: any other tag can change on a pull.",
            );
        }

        self::assertCount(1, array_unique($images), "Give every {$name} in both compose files the same version and digest.");
    }

    /** @return list<string> */
    private function images(string $name, string $compose): array
    {
        $text = (string) preg_replace('/^[ \t]*#.*$/m', '', $this->read($compose));

        preg_match_all("/^\s*image:\s*['\"]?((?:[^\s'\"]+\/)?{$name}(?![\w.-])[^\s'\"]*)/m", $text, $found);

        self::assertNotEmpty($found[1], "{$compose} names no {$name} image this test can read: adjust the test to the new form.");
        self::assertCount(
            (int) preg_match_all("/\bimage['\"]?\s*:[^\n#]*\b{$name}(?![\w.-])/", $text),
            $found[1],
            "{$compose} names a {$name} image in a form this test cannot read: write it as a plain `image:` line.",
        );

        return $found[1];
    }

    /** The lines of one service, without comments and blank lines. */
    private function service(string $name, string $compose): string
    {
        $text = (string) preg_replace('/^[ \t]*(#.*)?\n/m', '', $this->read($compose));

        self::assertSame(1, preg_match("/^  {$name}:\n((?:    .*\n)+)/m", $text, $block), "{$compose} has no {$name} service this test can read.");

        return $block[1];
    }

    private function read(string $path): string
    {
        $file = dirname(__DIR__, 3).'/'.$path;

        self::assertFileIsReadable($file);

        return (string) file_get_contents($file);
    }
}
