<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Tests\TestCase;
use Illuminate\Routing\Route;

final class StoredFilesHaveNoRouteTest extends TestCase
{
    public function test_no_disk_registers_a_route_to_its_files(): void
    {
        $routes = app('router')->getRoutes()->getRoutes();
        self::assertNotEmpty($routes);

        $storage = array_filter(
            $routes,
            static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'storage.')
                || str_starts_with($route->uri(), 'storage/'),
        );

        self::assertSame(
            [],
            array_values(array_map(static fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri(), $storage)),
            "Set 'serve' => false on every disk in config/filesystems.php: the app sends stored files through its own controllers.",
        );
    }
}
