<?php

declare(strict_types=1);

namespace Tests\Unit\Docker;

use PHPUnit\Framework\TestCase;

/** decision: the-compose-names-are-circas-own */
final class ComposeNamesTest extends TestCase
{
    public function test_the_compose_file_carries_no_other_stacks_name_or_port(): void
    {
        $compose = $this->compose();

        self::assertDoesNotMatchRegularExpression(
            '/health[-_ ]?tracker/i',
            $compose,
            'docker-compose.yml carries a health-tracker name, so on a machine that runs a stack of that name a command here acts on it.',
        );
        self::assertStringNotContainsString('3083', $compose, 'docker-compose.yml is back on port 3083, which another stack may hold.');
        self::assertDoesNotMatchRegularExpression('/^\s*container_name:/m', $compose, 'A fixed container name is shared by every stack on the machine.');
    }

    public function test_the_project_and_the_built_images_are_named_circa(): void
    {
        $compose = $this->compose();

        self::assertMatchesRegularExpression('/^name: circa$/m', $compose);
        self::assertSame(3, preg_match_all('/^    image: circa\/app:latest$/m', $compose), 'app, horizon and scheduler run the one app image.');
        self::assertSame(1, preg_match_all('/^    image: circa\/web:latest$/m', $compose));
    }

    private function compose(): string
    {
        $file = dirname(__DIR__, 3).'/docker-compose.yml';

        self::assertFileIsReadable($file);

        return (string) file_get_contents($file);
    }
}
