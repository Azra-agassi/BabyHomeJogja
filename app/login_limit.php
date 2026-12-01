<?php
declare(strict_types=1);

const LOGIN_WINDOW = 600;
const LOGIN_LIMIT = 5;
const LOGIN_IP_LIMIT = 20;

function login_recent_failures(array $failures, int $now): array
{
    return array_values(array_filter($failures, static fn($time) => is_int($time) && $time > $now - LOGIN_WINDOW));
}

function login_retry_after(array $failures, int $limit, int $now): int
{
    $count = count($failures);
    return $count < $limit ? 0 : max(0, $failures[$count - $limit] + LOGIN_WINDOW - $now);
}

function login_limit_directory(): ?string
{
    $temp = realpath(sys_get_temp_dir());
    $webRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__);
    $normalize = static fn(string $path) => strtolower(str_replace('\\', '/', $path)) . '/';
    if ($temp === false || str_starts_with($normalize($temp), $normalize($webRoot))) {
        return null;
    }

    $directory = $temp . DIRECTORY_SEPARATOR . 'babyhome-login-' . hash('sha256', __DIR__);
    if ((!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) || is_link($directory)) {
        return null;
    }
    if (DIRECTORY_SEPARATOR === '/' && (fileperms($directory) & 0077) !== 0) {
        return null;
    }
    return $directory;
}

function login_client_ip(): ?string
{
    if (!BABYHOME_TRUST_REMOTE_ADDR) {
        return null;
    }
    $address = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return null;
    }
    return hash('sha256', inet_pton($address));
}

/** Returns the authenticated user, if any, and the time until a blocked attempt may retry. */
function limited_login(string $username, callable $verify): array
{
    $now = time();
    $session = login_recent_failures($_SESSION['login_failures'] ?? [], $now);
    $retry = login_retry_after($session, LOGIN_LIMIT, $now);
    if ($retry > 0) {
        return [null, $retry];
    }

    $address = login_client_ip();
    $directory = $address !== null ? login_limit_directory() : null;
    $authenticate = static function () use ($verify, $session): ?array {
        $user = $verify();
        if ($user === null) {
            $_SESSION['login_failures'] = [...$session, time()];
        } else {
            unset($_SESSION['login_failures']);
        }
        return $user;
    };
    if ($directory === null) {
        return [$authenticate(), 0];
    }

    return login_with_ip_limit($directory, $address, $username, $authenticate);
}

function login_with_ip_limit(string $directory, string $address, string $username, callable $authenticate): array
{
    $base = $directory . DIRECTORY_SEPARATOR . substr($address, 0, 2);
    $lock = @fopen($base . '.lock', 'c');
    if ($lock === false) {
        return [$authenticate(), 0];
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            return [$authenticate(), 0];
        }

        // Each failure stores a timestamp and a hash of the normalized username.
        $path = $base . '.json';
        $state = is_file($path) ? json_decode((string) @file_get_contents($path), true) : [];
        $state = is_array($state) ? $state : [];
        $now = time();
        foreach ($state as $key => $failures) {
            $state[$key] = array_values(array_filter($failures, static fn(array $row) => $row[0] > $now - LOGIN_WINDOW));
            if ($state[$key] === []) {
                unset($state[$key]);
            }
        }
        $account = hash('sha256', strtolower(trim($username)));
        $ipFailures = $state[$address] ?? [];
        $accountFailures = array_values(array_filter($ipFailures, static fn(array $row) => $row[1] === $account));
        $retry = max(
            login_retry_after(array_column($ipFailures, 0), LOGIN_IP_LIMIT, $now),
            login_retry_after(array_column($accountFailures, 0), LOGIN_LIMIT, $now)
        );
        if ($retry > 0) {
            return [null, $retry];
        }

        $user = $authenticate();
        if ($user === null) {
            $state[$address][] = [time(), $account];
            login_write_limit_state($path, $state);
        }
        return [$user, 0];
    } finally {
        fclose($lock);
    }
}

function login_write_limit_state(string $path, array $state): void
{
    // Readers and writers hold the shard lock. Rename retains the last good file if a write fails.
    $staged = $path . '.tmp';
    $json = json_encode($state, JSON_THROW_ON_ERROR);
    if (@file_put_contents($staged, $json) === strlen($json)) {
        @rename($staged, $path);
    }
}
