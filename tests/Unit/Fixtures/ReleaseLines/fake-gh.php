<?php

/**
 * Stand-in for the GitHub CLI, used by ReleaseLinesTest to run the release workflow's
 * "mark Latest" step without touching GitHub.
 *
 * Serves the releases in releases.json for `gh api .../releases`, `gh release list` and
 * `gh release view`, and records which release gets marked as Latest, through either
 * `gh api -X PATCH .../releases/{id} -f make_latest=true` or `gh release edit {tag} --latest`.
 *
 * Environment:
 * - FAKE_GH_RELEASES: path of the releases fixture (REST API shape, newest created first).
 * - FAKE_GH_MARKS: file that receives one marked tag per line.
 * - FAKE_GH_LOG: file that receives every invocation as a JSON line.
 */

declare(strict_types=1);

$args = array_slice($argv, 1);
$releases = json_decode((string) file_get_contents((string) getenv('FAKE_GH_RELEASES')), true, flags: JSON_THROW_ON_ERROR);

file_put_contents((string) getenv('FAKE_GH_LOG'), json_encode($args) . PHP_EOL, FILE_APPEND);

function fail(string $message): never
{
    fwrite(STDERR, 'fake gh: ' . $message . PHP_EOL);
    exit(1);
}

function mark(string $tag): void
{
    file_put_contents((string) getenv('FAKE_GH_MARKS'), $tag . PHP_EOL, FILE_APPEND);
}

function findRelease(array $releases, callable $match): array
{
    foreach ($releases as $release) {
        if ($match($release)) {
            return $release;
        }
    }

    fail('no such release');
}

/** The release GitHub shows as Latest before the step runs: the newest created stable one. */
function currentLatest(array $releases): array
{
    return findRelease($releases, static fn (array $release): bool => ! $release['draft'] && ! $release['prerelease']);
}

/** Prints data as gh does: through --jq (raw output, like jq -r) when given, else as JSON. */
function output(mixed $data, ?string $jq): void
{
    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

    if ($jq === null) {
        echo $json, PHP_EOL;
        return;
    }

    $process = proc_open(['jq', '-r', $jq], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

    if (! is_resource($process)) {
        fail('jq is not available');
    }

    fwrite($pipes[0], $json);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    $code = proc_close($process);

    if ($code !== 0) {
        fail('jq failed: ' . $stderr);
    }

    echo $stdout;
}

/** Splits arguments into positionals and options; $valued lists options that take a value. */
function parse(array $args, array $valued): array
{
    $positionals = [];
    $options = [];

    for ($i = 0; $i < count($args); $i++) {
        $arg = $args[$i];

        if ($arg === '--') {
            array_push($positionals, ...array_slice($args, $i + 1));
            break;
        }

        if (str_starts_with($arg, '-') && $arg !== '-') {
            if (str_contains($arg, '=') && str_starts_with($arg, '--')) {
                [$name, $value] = explode('=', $arg, 2);
                $options[$name][] = $value;
                continue;
            }

            if (in_array($arg, $valued, true)) {
                $options[$arg][] = $args[++$i] ?? '';
                continue;
            }

            $options[$arg][] = true;
            continue;
        }

        $positionals[] = $arg;
    }

    return [$positionals, $options];
}

function option(array $options, string ...$names): mixed
{
    foreach ($names as $name) {
        if (isset($options[$name])) {
            return end($options[$name]);
        }
    }

    return null;
}

/** CLI (camelCase) shape of a release, as `gh release list/view --json` returns it. */
function cliShape(array $release, array $releases): array
{
    return [
        'tagName' => $release['tag_name'],
        'name' => $release['name'],
        'isDraft' => $release['draft'],
        'isPrerelease' => $release['prerelease'],
        'isLatest' => $release['id'] === currentLatest($releases)['id'],
        'createdAt' => $release['created_at'],
        'publishedAt' => $release['published_at'],
        'id' => $release['id'],
        'url' => $release['html_url'],
    ];
}

$command = $args[0] ?? '';

if ($command === 'api') {
    [$positionals, $options] = parse(array_slice($args, 1), [
        '-X', '--method', '-f', '--raw-field', '-F', '--field', '-q', '--jq', '-H', '--header', '--input', '-t', '--template', '--hostname', '--cache',
    ]);

    $endpoint = ltrim((string) ($positionals[0] ?? ''), '/');
    $fields = [];

    foreach (['-f', '--raw-field', '-F', '--field'] as $flag) {
        foreach ($options[$flag] ?? [] as $pair) {
            [$key, $value] = array_pad(explode('=', (string) $pair, 2), 2, '');
            $fields[$key] = $value;
        }
    }

    if (($input = option($options, '--input')) !== null) {
        $body = $input === '-' ? stream_get_contents(STDIN) : (string) file_get_contents((string) $input);
        $fields += (array) json_decode((string) $body, true);
    }

    $method = strtoupper((string) (option($options, '-X', '--method') ?? ($fields === [] ? 'GET' : 'POST')));
    $jq = option($options, '-q', '--jq');
    $path = (string) parse_url('/' . $endpoint, PHP_URL_PATH);

    if ($endpoint === 'graphql') {
        fail('graphql is not supported by this fake');
    }

    if (! preg_match('~^/?repos/[^/]+/[^/]+/releases(?:/(.*))?$~', $path, $match)) {
        fail('unsupported endpoint ' . $endpoint);
    }

    $rest = $match[1] ?? '';

    if ($method === 'GET' && $rest === '') {
        output($releases, $jq);
        exit(0);
    }

    if ($method === 'GET' && $rest === 'latest') {
        output(currentLatest($releases), $jq);
        exit(0);
    }

    if ($method === 'GET' && str_starts_with($rest, 'tags/')) {
        $tag = rawurldecode(substr($rest, 5));
        output(findRelease($releases, static fn (array $release): bool => $release['tag_name'] === $tag), $jq);
        exit(0);
    }

    if (ctype_digit($rest)) {
        $release = findRelease($releases, static fn (array $release): bool => $release['id'] === (int) $rest);

        if ($method === 'GET') {
            output($release, $jq);
            exit(0);
        }

        if ($method === 'PATCH') {
            $latest = $fields['make_latest'] ?? null;

            if ($latest === 'true' || $latest === true) {
                mark($release['tag_name']);
            }

            output($release, $jq);
            exit(0);
        }
    }

    fail('unsupported request ' . $method . ' ' . $endpoint);
}

if ($command === 'release') {
    $subcommand = $args[1] ?? '';
    [$positionals, $options] = parse(array_slice($args, 2), ['--json', '-q', '--jq', '-L', '--limit', '-R', '--repo', '-t', '--template', '-O', '--order']);
    $jq = option($options, '-q', '--jq');

    if ($subcommand === 'list') {
        $list = array_values(array_filter($releases, static function (array $release) use ($options): bool {
            if ($release['draft'] && isset($options['--exclude-drafts'])) {
                return false;
            }

            return ! ($release['prerelease'] && isset($options['--exclude-pre-releases']));
        }));

        if (strtolower((string) option($options, '-O', '--order')) === 'asc') {
            $list = array_reverse($list);
        }

        $list = array_slice($list, 0, (int) (option($options, '-L', '--limit') ?? 30));

        if (option($options, '--json') !== null) {
            output(array_map(static fn (array $release): array => cliShape($release, $releases), $list), $jq);
            exit(0);
        }

        foreach ($list as $release) {
            $shape = cliShape($release, $releases);
            $type = $shape['isLatest'] ? 'Latest' : ($shape['isDraft'] ? 'Draft' : ($shape['isPrerelease'] ? 'Pre-release' : ''));
            echo implode("\t", [$release['name'], $type, $release['tag_name'], $release['published_at']]), PHP_EOL;
        }

        exit(0);
    }

    if ($subcommand === 'view') {
        $tag = $positionals[0] ?? null;
        $release = $tag === null
            ? currentLatest($releases)
            : findRelease($releases, static fn (array $release): bool => $release['tag_name'] === $tag);

        output(cliShape($release, $releases), $jq);
        exit(0);
    }

    if ($subcommand === 'edit') {
        $tag = (string) ($positionals[0] ?? '');
        findRelease($releases, static fn (array $release): bool => $release['tag_name'] === $tag);
        $latest = option($options, '--latest');

        if ($latest === true || $latest === 'true') {
            mark($tag);
        }

        exit(0);
    }
}

if ($command === 'auth' && ($args[1] ?? '') === 'status') {
    exit(0);
}

fail('unsupported command ' . implode(' ', $args));
