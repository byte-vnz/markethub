<?php
$root = dirname(__DIR__, 2);
$run = getenv('MARKETHUB_RECORD_ACTIONS_RUN');
if (!preg_match('/^[a-f0-9]{32}$/D', (string) $run)) {
    throw new RuntimeException('Invalid disposable browser run identifier.');
}
$preview = $root.'/.qa/record-actions/'.$run;
$database = $preview.'/fixture.sqlite';
$origin = 'http://127.0.0.1:18895';
if (PHP_SAPI !== 'cli' && (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:18895')) {
    http_response_code(403); return;
}
if (!is_file($database) || !is_file($preview.'/.env') || is_file($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Disposable preview configuration refused.');
}
if (PHP_SAPI === 'cli-server') {
    $url = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (preg_match('~^/assets/[a-z0-9.-]+$~D', $url) && is_file($root.'/public'.$url)) { return false; }
    $_SERVER['SCRIPT_NAME'] = '/index.php'; $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $root.'/public/index.php';
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($preview);
$app->useStoragePath($preview.'/storage');
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($database, $preview, $origin, $root) {
    $config = $app['config'];
    if ($app->environment() !== 'testing' || $config['database.default'] !== 'sqlite' ||
        realpath($config['database.connections.sqlite.database']) !== realpath($database) ||
        $config['database.connections.sqlite.url'] || $config['app.url'] !== $origin) {
        throw new RuntimeException('Disposable SQLite guard refused.');
    }
    $config->set('database.connections', ['sqlite'=>$config['database.connections.sqlite']]);
    $config->set('session.files', $preview.'/storage/framework/sessions');
    $config->set('view.compiled', $preview.'/storage/framework/views');
    $config->set('filesystems.disks.local.root', $preview.'/storage/app');
    $config->set('filesystems.disks.public.root', $preview.'/storage/app/public');
    $config->set('contracts.source_path', $root.'/storage/app/private/references/v04_San_Pedro_Public_Market_Lease_Template.docx');
    $config->set('billing.fixed_day_enabled', false);
    $config->set('billing.default_interval_days', 7);
});
if (PHP_SAPI === 'cli') {
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    if (($argv[1] ?? '') === '--verify-reconciliation') {
        require __DIR__.'/record-actions-fixture.php';
        verifyRecordActionReconciliation();
        file_put_contents($preview.'/reconciled', 'Fictional reconciliation verified');
        return;
    }
    if ($kernel->call('migrate', ['--force'=>true]) ||
        $kernel->call('db:seed', ['--class'=>'Database\\Seeders\\RoleSeeder','--force'=>true])) {
        throw new RuntimeException('Disposable fixture setup failed.');
    }
    require __DIR__.'/record-actions-fixture.php';
    recordActionsFixture(env('DEMO_PASSWORD'));
    file_put_contents($preview.'/ready', 'Fictional record-action fixture');
    return;
}
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
