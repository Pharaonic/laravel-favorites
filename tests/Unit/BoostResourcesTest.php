<?php

declare(strict_types=1);

const BOOST_ROOT = __DIR__.'/../../resources/boost';

test('the guideline exists and names the skill', function () {
    $guideline = (string) file_get_contents(BOOST_ROOT.'/guidelines/core.blade.php');

    expect($guideline)->toContain('pharaonic/laravel-favorites')
        ->toContain('favorites-development')
        ->and(substr_count($guideline, '@verbatim'))->toBe(substr_count($guideline, '@endverbatim'));
});

test('every skill has frontmatter matching its folder', function () {
    $skills = glob(BOOST_ROOT.'/skills/*/SKILL.md') ?: [];
    expect($skills)->not->toBe([]);

    foreach ($skills as $path) {
        $contents = (string) file_get_contents($path);
        expect(preg_match('/\A---\n(.*?)\n---\n/s', $contents, $match))->toBe(1, $path.' starts with YAML frontmatter.');

        $fields = [];

        foreach (explode("\n", $match[1]) as $line) {
            if (preg_match('/^([a-z]+):\s*(.+)$/', $line, $field) === 1) {
                $fields[$field[1]] = $field[2];
            }
        }

        expect($fields['name'] ?? null)->toBe(basename(dirname($path)))
            ->and(trim($fields['description'] ?? ''))->not->toBe('');
    }
});

test('the resources name only public classes of the package', function () {
    $files = array_merge([BOOST_ROOT.'/guidelines/core.blade.php'], glob(BOOST_ROOT.'/skills/*/SKILL.md') ?: []);

    foreach ($files as $path) {
        preg_match_all('/Pharaonic\\\\Laravel\\\\Favorites\\\\[A-Za-z\\\\]+/', (string) file_get_contents($path), $matches);

        foreach ($matches[0] as $class) {
            expect(class_exists($class) || trait_exists($class))->toBeTrue($class.' in '.basename($path))
                ->and($class)->not->toContain('\\Support\\');
        }
    }
});
