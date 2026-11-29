<?php

// Checked out on its own (its own vendor/), or installed in an application's
// vendor/omnipack/company (a path repository's symlink: /srv/omnipack/company in
// the containers) - the application's autoloader then, which does not know
// this bundle's autoload-dev: the test namespace is registered here, and the
// classes under test are this checkout's.
foreach (array_filter([
    getenv('COMPANY_AUTOLOAD') ?: null,
    __DIR__.'/../vendor/autoload.php',
    getcwd().'/vendor/autoload.php',
    __DIR__.'/../../../autoload.php',
    '/srv/app/vendor/autoload.php',
]) as $autoload) {
    if (is_file($autoload)) {
        $loader = require $autoload;
        if ($loader instanceof \Composer\Autoload\ClassLoader) {
            $loader->addPsr4('Base\\Company\\Tests\\', __DIR__);

            // Its own classes (prepended: this checkout's, whatever the host installs)
            // and those of the omnipack/* bundles it requires or suggests, read beside this
            // checkout (the workspace) after the host's own.
            $composer = static fn (string $directory): array => json_decode((string) file_get_contents($directory.'/composer.json'), true) ?: [];
            foreach ($composer(__DIR__.'/..')['autoload']['psr-4'] ?? [] as $namespace => $path) {
                $loader->addPsr4($namespace, __DIR__.'/../'.$path, true);
            }
            $required = array_keys(($composer(__DIR__.'/..')['require'] ?? []) + ($composer(__DIR__.'/..')['suggest'] ?? []));
            for ($seen = []; null !== $package = array_shift($required);) {
                $sibling = __DIR__.'/../../'.substr($package, \strlen('omnipack/'));
                if (!str_starts_with($package, 'omnipack/') || isset($seen[$package]) || !is_file($sibling.'/composer.json')) {
                    continue;
                }
                $seen[$package] = true;
                foreach ($composer($sibling)['autoload']['psr-4'] ?? [] as $namespace => $path) {
                    $loader->addPsr4($namespace, $sibling.'/'.$path);
                }
                array_push($required, ...array_keys(($composer($sibling)['require'] ?? []) + ($composer($sibling)['suggest'] ?? [])));
            }
        }

        // In a site's container the site's kernel is there: the settings page's form is built by it.
        if (class_exists('App\\Kernel') && !isset($_SERVER['KERNEL_CLASS'])) {
            $_SERVER['KERNEL_CLASS'] = $_ENV['KERNEL_CLASS'] = 'App\\Kernel';
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
            $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '0';
        }

        return;
    }
}

throw new RuntimeException('No composer autoloader found.');
