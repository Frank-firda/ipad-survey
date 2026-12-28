<?php

namespace Tests\Unit;

use Tests\TestCase;

class DependencyManifestTest extends TestCase
{
    public function test_composer_requires_php_84_and_uses_the_project_name(): void
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

        $this->assertSame('firda/ipad-survey', $composer['name']);
        $this->assertSame('iPad-enquête voor workshops, met kiosk en beheer.', $composer['description']);
        $this->assertSame('^8.4', $composer['require']['php']);
    }

    public function test_unused_tailwind_vite_plugin_is_not_installed(): void
    {
        $package = json_decode((string) file_get_contents(base_path('package.json')), true);

        $this->assertArrayNotHasKey('@tailwindcss/vite', $package['devDependencies'] ?? []);
        $this->assertArrayHasKey('tailwindcss', $package['devDependencies'] ?? []);
        $this->assertFileDoesNotExist(base_path('node_modules/@tailwindcss/vite'));
    }
}
