<?php

// Each CI partition has a separate runner and MariaDB. No shared-worker databases/files.
$shard = $argv[1] ?? '';
if (! in_array($shard, ['1', '2'], true) || getenv('APP_ENV') !== 'testing') {
    fwrite(STDERR, "La partición backend requiere APP_ENV=testing y partición 1 o 2.\n");
    exit(1);
}
$root = dirname(__DIR__, 2);
$files = [];
foreach (['Feature', 'Unit'] as $suite) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/tests/'.$suite));
    foreach ($iterator as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
            $files[] = realpath($file->getPathname());
        }
    }
}
usort($files, fn ($left, $right) => strcmp(str_replace('\\', '/', $left), str_replace('\\', '/', $right)));
$selected = array_values(array_filter($files, fn ($file, $index) => $index % 2 === (int) $shard - 1, ARRAY_FILTER_USE_BOTH));
$configuration = simplexml_load_file($root.'/phpunit.xml');
$configuration['bootstrap'] = $root.'/vendor/autoload.php';
while (isset($configuration->testsuites->testsuite[0])) {
    unset($configuration->testsuites->testsuite[0]);
}
$suite = $configuration->testsuites->addChild('testsuite');
$suite->addAttribute('name', 'CI-'.$shard);
foreach ($selected as $file) {
    $suite->addChild('file', htmlspecialchars($file, ENT_XML1));
}
foreach ($configuration->source->include->directory as $directory) {
    $directory[0] = $root.'/'.(string) $directory;
}
$output = $root.'/storage/framework/testing';
if (! is_dir($output)) {
    mkdir($output, 0777, true);
}
$path = $output.'/ci-backend-'.$shard.'.xml';
$configuration->asXML($path);
file_put_contents($output.'/ci-backend-'.$shard.'-files.json', json_encode($selected, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo 'Partición '.$shard.': '.count($selected).' de '.count($files)." archivos.\n";
$junit = $output.'/ci-backend-'.$shard.'-junit.xml';
if (is_file($junit)) {
    unlink($junit);
}
// Artisan adds its own configuration argument; invoke Pest directly for this explicit suite.
$process = proc_open([PHP_BINARY, $root.'/vendor/pestphp/pest/bin/pest', '--configuration='.$path,
    '--log-junit='.$output.'/ci-backend-'.$shard.'-junit.xml'], [STDIN, STDOUT, STDERR], $pipes, $root);
$code = is_resource($process) ? proc_close($process) : 1;
if ($code === 0 && (! is_file($junit) || count(simplexml_load_file($junit)->xpath('//testcase')) === 0)) {
    fwrite(STDERR, "La partición no produjo evidencia de casos ejecutados.\n");
    $code = 1;
}
exit($code);
