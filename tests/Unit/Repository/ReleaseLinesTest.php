<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Two release lines: main ships 3.9.x, branch 3.8 ships maintenance releases (3.8.x).
 *
 * These tests read the repository's own CI and release configuration on the main line.
 */
class ReleaseLinesTest extends TestCase
{
    private const MAINTENANCE_BRANCH = '3.8';

    private const BACKPORT_LABEL = 'backport 3.8';

    private const MAIN_DEVELOPMENT_ALIAS = '3.9.x-dev';

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function path(string $relative): string
    {
        return self::root() . '/' . $relative;
    }

    private function yaml(string $relative): array
    {
        $file = self::path($relative);
        $this->assertFileExists($file);

        if (class_exists(Yaml::class)) {
            $document = Yaml::parseFile($file);
        } elseif (function_exists('yaml_parse_file')) {
            $document = yaml_parse_file($file);

            // ext-yaml reads the unquoted "on" key as boolean true (YAML 1.1).
            if (is_array($document) && ! array_key_exists('on', $document) && array_key_exists(1, $document)) {
                $document['on'] = $document[1];
                unset($document[1]);
            }
        } else {
            $this->markTestSkipped('Neither symfony/yaml nor ext-yaml is available to parse workflows.');
        }

        $this->assertIsArray($document, $relative . ' does not parse to a YAML mapping.');

        return $document;
    }

    private function json(string $relative): array
    {
        $file = self::path($relative);
        $this->assertFileExists($file);

        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    private function workflow(string $name): array
    {
        return $this->yaml('.github/workflows/' . $name);
    }

    /** Branch filter of a workflow trigger, as strings. */
    private function branchFilter(array $workflow, string $event): array
    {
        $trigger = $workflow['on'][$event] ?? null;
        $this->assertIsArray($trigger, sprintf('Workflow has no "%s" trigger with a branch filter.', $event));

        return array_map('strval', (array) ($trigger['branches'] ?? []));
    }

    /** Every step of the workflow, with the id of the job it belongs to and its index in that job. */
    private function steps(array $workflow): array
    {
        $steps = [];

        foreach ($workflow['jobs'] ?? [] as $jobId => $job) {
            foreach ($job['steps'] ?? [] as $index => $step) {
                $steps[] = ['job' => (string) $jobId, 'index' => $index, 'step' => $step];
            }
        }

        return $steps;
    }

    private function stepUsing(array $workflow, string $action): array
    {
        foreach ($this->steps($workflow) as $entry) {
            if (str_starts_with((string) ($entry['step']['uses'] ?? ''), $action . '@')) {
                return $entry;
            }
        }

        $this->fail(sprintf('No step uses %s.', $action));
    }

    private static function withoutWhitespace(string $value): string
    {
        return (string) preg_replace('/\s+/', '', $value);
    }

    // Release Please on both lines.

    public function test_release_please_runs_on_pushes_to_main_and_the_maintenance_branch(): void
    {
        $branches = $this->branchFilter($this->workflow('release-please.yml'), 'push');

        $this->assertContains('main', $branches);
        $this->assertContains(self::MAINTENANCE_BRANCH, $branches);
    }

    public function test_release_please_targets_the_branch_it_was_pushed_to(): void
    {
        $step = $this->stepUsing($this->workflow('release-please.yml'), 'googleapis/release-please-action')['step'];

        $this->assertSame(
            '${{github.ref_name}}',
            self::withoutWhitespace((string) ($step['with']['target-branch'] ?? '')),
            'release-please-action must get target-branch: ${{ github.ref_name }}.'
        );
    }

    public function test_main_does_not_force_patch_only_versions(): void
    {
        $config = $this->json('release-please-config.json');
        $versionings = [$config['versioning'] ?? null];

        foreach ($config['packages'] ?? [] as $package) {
            $versionings[] = $package['versioning'] ?? null;
        }

        $this->assertNotContains('always-bump-patch', $versionings, 'Only the 3.8 branch bumps patch versions for features.');
    }

    // CI runs for pull requests and pushes on the maintenance branch.

    public static function branchFilteredTriggers(): array
    {
        return [
            'mago pull requests' => ['mago.yml', 'pull_request'],
            'mago auto-fix pull requests' => ['mago-pr-fix.yml', 'pull_request'],
            'portman pull requests' => ['portman.yml', 'pull_request'],
            'tests pushes' => ['tests.yml', 'push'],
            'tests pull requests' => ['tests.yml', 'pull_request'],
            'trusted fork tests' => ['trusted-fork-tests.yml', 'pull_request_target'],
        ];
    }

    #[DataProvider('branchFilteredTriggers')]
    public function test_ci_runs_for_main_and_the_maintenance_branch(string $workflow, string $event): void
    {
        $branches = $this->branchFilter($this->workflow($workflow), $event);

        $this->assertContains('main', $branches);
        $this->assertContains(self::MAINTENANCE_BRANCH, $branches);
    }

    private function trustedForkDispatchStep(): array
    {
        foreach ($this->steps($this->workflow('trusted-fork-tests.yml')) as $entry) {
            if (str_contains((string) ($entry['step']['with']['script'] ?? ''), 'createWorkflowDispatch')) {
                return $entry['step'];
            }
        }

        $this->fail('trusted-fork-tests.yml no longer dispatches the Tests workflow.');
    }

    public function test_trusted_fork_tests_dispatch_the_tests_workflow_on_the_pull_requests_base_branch(): void
    {
        $step = $this->trustedForkDispatchStep();
        $script = (string) $step['with']['script'];

        $this->assertMatchesRegularExpression('/createWorkflowDispatch\(\{(.*?)\}\)/s', $script);
        preg_match('/createWorkflowDispatch\(\{(.*?)\}\)/s', $script, $call);

        // The script already has a `ref` variable (the ci/pr-N ref), so the dispatch names its ref explicitly.
        $this->assertSame(1, preg_match('/\bref\s*:\s*([^,\n]+)/', $call[1], $ref), 'The dispatch passes no explicit ref.');
        $value = trim($ref[1]);
        $isLiteral = (bool) preg_match('/^([\'"])[^\'"]*\1$/', $value)
            || (str_starts_with($value, '`') && ! str_contains($value, '${'));

        $this->assertFalse($isLiteral, sprintf('Tests are dispatched on the fixed ref %s instead of the base branch.', $value));

        $this->assertMatchesRegularExpression(
            '/base\.ref|base_ref/',
            $script . json_encode($step['env'] ?? []),
            'The dispatch ref must come from the pull request\'s base branch.'
        );
    }

    public function test_trusted_fork_tests_link_to_the_runs_on_the_pull_requests_base_branch(): void
    {
        $script = (string) $this->trustedForkDispatchStep()['with']['script'];

        $this->assertFalse(str_contains($script, 'branch:main'), 'The runs link still filters on main.');
    }

    // Backports from main to 3.8.

    private function backportStep(): array
    {
        return $this->stepUsing($this->workflow('backport.yml'), 'korthout/backport-action');
    }

    /** Conditions that guard the backport step: its job's if and its own if. */
    private function backportConditions(): string
    {
        $workflow = $this->workflow('backport.yml');
        $entry = $this->backportStep();

        return ($workflow['jobs'][$entry['job']]['if'] ?? '') . "\n" . ($entry['step']['if'] ?? '');
    }

    public function test_backport_runs_when_a_pull_request_into_main_is_closed_or_labeled(): void
    {
        $trigger = $this->workflow('backport.yml')['on']['pull_request_target'] ?? null;
        $this->assertIsArray($trigger, 'backport.yml must run on pull_request_target.');

        $types = array_map('strval', (array) ($trigger['types'] ?? []));
        $this->assertContains('closed', $types);
        $this->assertContains('labeled', $types, 'Labeling a PR after it merged must also backport it.');

        if (isset($trigger['branches'])) {
            $this->assertContains('main', array_map('strval', (array) $trigger['branches']));
        }
    }

    public function test_backport_only_runs_for_merged_pull_requests(): void
    {
        $this->assertStringContainsString('github.event.pull_request.merged', $this->backportConditions());
    }

    public function test_backport_label_targets_the_maintenance_branch(): void
    {
        $with = $this->backportStep()['step']['with'] ?? [];
        $targets = array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($with['target_branches'] ?? '')) ?: []));

        if (in_array(self::MAINTENANCE_BRANCH, $targets, true)) {
            $this->assertStringContainsString(self::BACKPORT_LABEL, $this->backportConditions(), 'A fixed 3.8 target must only run for PRs labeled "backport 3.8".');

            return;
        }

        // korthout/backport-action's default label_pattern.
        $pattern = (string) ($with['label_pattern'] ?? '^backport ([^ ]+)$');

        $this->assertSame(1, preg_match('~' . str_replace('~', '\~', $pattern) . '~', self::BACKPORT_LABEL, $match), 'The label pattern does not match "backport 3.8".');
        $this->assertSame(self::MAINTENANCE_BRANCH, $match[1] ?? null, 'The "backport 3.8" label must target branch 3.8.');
    }

    public function test_backport_pull_requests_keep_the_original_conventional_title(): void
    {
        $title = trim((string) ($this->backportStep()['step']['with']['pull_title'] ?? ''));

        // The action's default title, "[Backport ${target_branch}] ${pull_title}", breaks the conventional prefix.
        $this->assertStringStartsWith('${pull_title}', $title, 'Backport PR titles must start with the original title.');
    }

    public function test_backport_checks_out_the_repository_before_cherry_picking(): void
    {
        $workflow = $this->workflow('backport.yml');
        $entry = $this->backportStep();
        $before = array_slice($workflow['jobs'][$entry['job']]['steps'], 0, $entry['index']);

        $checkouts = array_filter($before, static fn (array $step): bool => str_starts_with((string) ($step['uses'] ?? ''), 'actions/checkout@'));

        $this->assertNotEmpty($checkouts, 'korthout/backport-action needs the repository checked out first.');
    }

    public function test_backport_may_push_branches_and_open_pull_requests(): void
    {
        $workflow = $this->workflow('backport.yml');
        $entry = $this->backportStep();
        $token = (string) ($entry['step']['with']['github_token'] ?? '');

        if (str_contains($token, 'secrets.')) {
            $this->assertStringNotContainsString('secrets.GITHUB_TOKEN', $token);

            return;
        }

        $permissions = $workflow['jobs'][$entry['job']]['permissions'] ?? $workflow['permissions'] ?? [];

        $this->assertSame('write', $permissions['contents'] ?? null, 'The backport job must be able to push the backport branch.');
        $this->assertSame('write', $permissions['pull-requests'] ?? null, 'The backport job must be able to open the backport PR.');
    }

    // Packagist versions of main.

    public function test_main_is_aliased_as_the_3_9_development_line(): void
    {
        $composer = $this->json('composer.json');

        $this->assertSame(self::MAIN_DEVELOPMENT_ALIAS, $composer['extra']['branch-alias']['dev-main'] ?? null);
    }

    public function test_composer_json_passes_composer_validate(): void
    {
        $composer = trim((string) shell_exec('command -v composer 2>/dev/null'));

        if ($composer === '') {
            $this->markTestSkipped('Composer is not available.');
        }

        $process = proc_open(
            [$composer, 'validate', '--no-check-publish', '--no-interaction', '--no-ansi'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            self::root()
        );
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($process);

        $this->assertSame(0, $code, $output);
    }

    // GitHub "Latest" stays on the highest version.

    /** The step that marks a release as Latest, with the job it belongs to. */
    private function markLatestStep(array $workflow): array
    {
        foreach ($this->steps($workflow) as $entry) {
            $run = (string) ($entry['step']['run'] ?? '');

            if (str_contains($run, 'make_latest') || preg_match('/--latest\b/', $run)) {
                return $entry;
            }
        }

        $this->fail('release-please.yml has no run step that marks a release as Latest with gh.');
    }

    public function test_latest_release_is_only_re_marked_after_a_release_is_created(): void
    {
        $workflow = $this->workflow('release-please.yml');
        $entry = $this->markLatestStep($workflow);
        $conditions = ($workflow['jobs'][$entry['job']]['if'] ?? '') . "\n" . ($entry['step']['if'] ?? '');

        $this->assertMatchesRegularExpression('/outputs\.releases?_created/', $conditions);
    }

    public function test_highest_stable_version_is_marked_latest_after_a_release(): void
    {
        foreach (['bash', 'jq'] as $tool) {
            if (trim((string) shell_exec('command -v ' . $tool . ' 2>/dev/null')) === '') {
                $this->markTestSkipped($tool . ' is not available.');
            }
        }

        $workflow = $this->workflow('release-please.yml');
        $entry = $this->markLatestStep($workflow);
        $step = $entry['step'];
        $shell = (string) ($step['shell'] ?? 'bash');
        $this->assertMatchesRegularExpression('/^(bash|sh)\b/', $shell, 'The Latest step must run in bash or sh.');

        $dir = sys_get_temp_dir() . '/magewire-release-lines-' . bin2hex(random_bytes(6));
        mkdir($dir . '/bin', 0777, true);

        try {
            $gh = $dir . '/bin/gh';
            file_put_contents($gh, sprintf("#!/bin/sh\nexec %s %s \"\$@\"\n", escapeshellarg(PHP_BINARY), escapeshellarg(__DIR__ . '/../Fixtures/ReleaseLines/fake-gh.php')));
            chmod($gh, 0755);

            $script = $dir . '/step.sh';
            file_put_contents($script, self::expand((string) $step['run']));

            $env = [
                'PATH' => $dir . '/bin:' . getenv('PATH'),
                'HOME' => $dir,
                'GH_TOKEN' => 'fake-token',
                'GITHUB_TOKEN' => 'fake-token',
                'GITHUB_REPOSITORY' => 'magewirephp/magewire',
                'GITHUB_REPOSITORY_OWNER' => 'magewirephp',
                'GITHUB_REF_NAME' => self::MAINTENANCE_BRANCH,
                'GITHUB_SERVER_URL' => 'https://github.com',
                'GITHUB_API_URL' => 'https://api.github.com',
                'GITHUB_OUTPUT' => $dir . '/output',
                'GITHUB_STEP_SUMMARY' => $dir . '/summary',
                'GITHUB_ENV' => $dir . '/env',
                'FAKE_GH_RELEASES' => __DIR__ . '/../Fixtures/ReleaseLines/releases.json',
                'FAKE_GH_MARKS' => $dir . '/marks',
                'FAKE_GH_LOG' => $dir . '/gh.log',
            ];

            $declared = ($workflow['env'] ?? []) + ($workflow['jobs'][$entry['job']]['env'] ?? []);
            $declared = ($step['env'] ?? []) + $declared;

            foreach ($declared as $name => $value) {
                $env[(string) $name] = self::expand((string) $value);
            }

            $command = str_starts_with($shell, 'sh')
                ? ['sh', '-e', $script]
                : ['bash', '--noprofile', '--norc', '-eo', 'pipefail', $script];

            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir, $env);
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            $code = proc_close($process);

            $calls = is_file($dir . '/gh.log') ? (string) file_get_contents($dir . '/gh.log') : '';
            $context = "Step output:\n" . $output . "\ngh calls:\n" . $calls;

            $this->assertSame(0, $code, $context);

            $marks = is_file($dir . '/marks') ? array_values(array_filter(explode(PHP_EOL, (string) file_get_contents($dir . '/marks')))) : [];

            // 3.8.2 was created last, 3.10.0-rc.1 is a prerelease, 4.0.0 a draft: 3.9.10 is the highest stable version.
            $this->assertSame(['3.9.10'], array_values(array_unique($marks)), $context);
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    /** Resolves the ${{ }} expressions a run step may use, as GitHub Actions would after a 3.8 release. */
    private static function expand(string $value): string
    {
        return (string) preg_replace_callback('/\$\{\{\s*(.*?)\s*\}\}/', static function (array $match): string {
            $expression = $match[1];

            return match (true) {
                $expression === 'github.repository' => 'magewirephp/magewire',
                $expression === 'github.repository_owner' => 'magewirephp',
                $expression === 'github.event.repository.name' => 'magewire',
                $expression === 'github.ref_name' => self::MAINTENANCE_BRANCH,
                $expression === 'github.token', str_starts_with($expression, 'secrets.') => 'fake-token',
                (bool) preg_match('/outputs\.releases?_created$/', $expression) => 'true',
                default => '',
            };
        }, $value);
    }

    // Documentation and syntax.

    public function test_contributing_explains_the_two_release_lines_and_the_backport_flow(): void
    {
        $contributing = (string) file_get_contents(self::path('CONTRIBUTING.md'));

        $this->assertTrue(str_contains($contributing, '3.9'), 'CONTRIBUTING.md must name the 3.9 line on main.');
        $this->assertSame(1, preg_match('/`?3\.8`? branch|branch `?3\.8`?/i', $contributing), 'CONTRIBUTING.md must name the 3.8 maintenance branch.');
        $this->assertTrue(stripos($contributing, self::BACKPORT_LABEL) !== false, 'CONTRIBUTING.md must explain the "backport 3.8" label.');
        $this->assertTrue(stripos($contributing, 'patch') !== false, 'CONTRIBUTING.md must say 3.8 features ship as patch versions.');
    }

    public static function changedYamlFiles(): array
    {
        return array_map(static fn (string $file): array => [$file], [
            'release-please.yml' => '.github/workflows/release-please.yml',
            'mago.yml' => '.github/workflows/mago.yml',
            'mago-pr-fix.yml' => '.github/workflows/mago-pr-fix.yml',
            'portman.yml' => '.github/workflows/portman.yml',
            'tests.yml' => '.github/workflows/tests.yml',
            'trusted-fork-tests.yml' => '.github/workflows/trusted-fork-tests.yml',
            'backport.yml' => '.github/workflows/backport.yml',
        ]);
    }

    #[DataProvider('changedYamlFiles')]
    public function test_changed_workflows_parse(string $file): void
    {
        $workflow = $this->yaml($file);

        $this->assertArrayHasKey('on', $workflow);
        $this->assertNotEmpty($workflow['jobs'] ?? []);
    }

    public static function changedJsonFiles(): array
    {
        return [
            'composer.json' => ['composer.json'],
            'release-please-config.json' => ['release-please-config.json'],
            '.release-please-manifest.json' => ['.release-please-manifest.json'],
        ];
    }

    #[DataProvider('changedJsonFiles')]
    public function test_changed_json_parses(string $file): void
    {
        $this->assertIsArray($this->json($file));
    }

    public function test_changed_workflows_pass_actionlint(): void
    {
        $actionlint = trim((string) shell_exec('command -v actionlint 2>/dev/null'));

        if ($actionlint === '') {
            $this->markTestSkipped('actionlint is not available.');
        }

        $files = array_map(static fn (array $file): string => $file[0], self::changedYamlFiles());
        $process = proc_open(array_merge([$actionlint, '-no-color'], $files), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, self::root());
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($process);

        $this->assertSame(0, $code, $output);
    }
}
