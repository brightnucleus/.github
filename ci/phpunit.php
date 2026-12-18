<?php declare(strict_types=1);

// Run from the package root after installing development dependencies.
function fail(string $message): void
{
    fwrite(STDERR, "$message\n");
    exit(1);
}

function configuration(): string
{
    $file = getenv('BN_CONFIG') ?: '';
    if ($file === '') {
        $configs = array_filter(['phpunit.xml', 'phpunit.xml.dist'], 'is_file');
        if (!$configs) {
            fail('Missing phpunit.xml or phpunit.xml.dist.');
        }
        if (count($configs) > 1) {
            fail('Both PHPUnit configurations exist. Select one with BN_CONFIG.');
        }
        $file = reset($configs);
    }
    $path = realpath($file);
    if (!$path || !is_file($path) || !str_starts_with($path, getcwd() . DIRECTORY_SEPARATOR)) {
        fail("Missing PHPUnit configuration inside the package: $file");
    }
    if (trim((string) file_get_contents($path)) === '') {
        fail("Empty PHPUnit configuration: $file");
    }
    return $path;
}

function report(string $file): SimpleXMLElement
{
    $xml = is_file($file) ? simplexml_load_file($file, options: LIBXML_NONET) : false;
    if ($xml === false) {
        fail("Missing or invalid PHPUnit report: $file");
    }
    return $xml;
}

$config = configuration();
$minimum = filter_var(getenv('BN_MIN_TESTS') === false ? '1' : getenv('BN_MIN_TESTS'),
    FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($minimum === false) {
    fail('BN_MIN_TESTS must be a positive integer.');
}
if (!is_file('vendor/bin/phpunit')) {
    fail('Missing vendor/bin/phpunit. Check the development dependencies.');
}
$directory = (getenv('RUNNER_TEMP') ?: sys_get_temp_dir()) . '/bn-phpunit-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    fail('Cannot create a fresh PHPUnit report directory.');
}
register_shutdown_function(static function () use ($directory): void {
    if (is_file("$directory/junit.xml")) {
        unlink("$directory/junit.xml");
    }
    if (!is_file("$directory/clover.xml")) {
        rmdir($directory);
    }
});

$coverage = getenv('BN_MODE') === 'coverage';
$command = [
    PHP_BINARY, 'vendor/bin/phpunit', '--configuration', $config, '--log-junit', "$directory/junit.xml",
    '--fail-on-risky', '--fail-on-warning', '--fail-on-incomplete', '--fail-on-skipped',
    ...($coverage ? ['--coverage-clover', "$directory/clover.xml"] : ['--no-coverage']),
];
echo "Package ", getcwd(), "\nConfiguration $config\nRunner ", realpath('vendor/bin/phpunit'), "\n";
$process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
if (!$process) {
    fail('Could not launch PHPUnit.');
}
$status = proc_close($process);
$xml = report("$directory/junit.xml");
$tests = count($xml->xpath('//testcase'));
$skipped = count($xml->xpath('//testcase/skipped'));
$failed = count($xml->xpath('//testcase[failure or error or warning]'));
$summary = "PHP " . PHP_VERSION . " · $tests tests, $skipped skipped, $failed failed (minimum $minimum)";
echo $summary, "\n";
if ($file = getenv('GITHUB_STEP_SUMMARY')) {
    file_put_contents($file, "$summary\n", FILE_APPEND);
}
if ($status !== 0 || $skipped || $failed || $tests < $minimum) {
    fail("Required suite failed or did not run in full. PHPUnit exit $status.");
}
if ($coverage) {
    $file = "$directory/clover.xml";
    $clover = report($file);
    if ((int) $clover->project->metrics['statements'] < 1) {
        fail('Clover contains no executable statements. Check the coverage driver and source filter.');
    }
    echo "Clover report $file\n";
    if ($output = getenv('GITHUB_OUTPUT')) {
        file_put_contents($output, "clover=$file\n", FILE_APPEND);
    }
}
