<?php
/**
 * Boels Spoedverhuur — maildiagnose (blijft staan, alleen met DEPLOY_SECRET).
 *   https://spoedverhuur.sorai.nl/__mailcheck.php?k=<DEPLOY_SECRET>            → instellingen + laatste mailtaken
 *   https://spoedverhuur.sorai.nl/__mailcheck.php?k=<DEPLOY_SECRET>&test=adres → stuurt daarnaast één testmail
 * Toont nooit het SMTP-wachtwoord.
 */
$secret = null;
foreach ([__DIR__ . '/../laravel_app/.env', __DIR__ . '/../.env'] as $envFile) {
    if (file_exists($envFile) && preg_match('/^DEPLOY_SECRET=(.+)$/m', file_get_contents($envFile), $m)) { $secret = trim($m[1]); break; }
}
if ($secret === null || ! hash_equals($secret, (string) ($_GET['k'] ?? ''))) { http_response_code(403); exit('forbidden'); }
header('Content-Type: text/plain; charset=utf-8');
$root = null;
foreach ([__DIR__ . '/../laravel_app', __DIR__ . '/..'] as $p) { if (file_exists($p . '/vendor/autoload.php')) { $root = realpath($p); break; } }
require $root . '/vendor/autoload.php';
$app = require_once $root . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "Spoedverhuur — maildiagnose " . date('Y-m-d H:i:s') . "\n" . str_repeat('=', 60) . "\n";
$mailer = config('mail.default');
echo "MAIL_MAILER        : $mailer\n";
echo "MAIL_HOST/PORT     : " . config("mail.mailers.$mailer.host") . ':' . config("mail.mailers.$mailer.port") . " (" . (config("mail.mailers.$mailer.scheme") ?: config("mail.mailers.$mailer.encryption") ?: 'geen scheme/encryption') . ")\n";
echo "MAIL_USERNAME      : " . (config("mail.mailers.$mailer.username") ?: '-') . "\n";
echo "MAIL_PASSWORD      : " . (config("mail.mailers.$mailer.password") ? 'ingesteld' : 'LEEG') . "\n";
echo "MAIL_FROM          : " . config('mail.from.address') . " <" . config('mail.from.name') . ">\n";
echo "test_modus         : " . (setting('test_modus', 1) ? 'AAN' : 'uit') . "\n";
echo "test_adres         : " . setting('test_adres', '-') . "\n";
echo "mail_van_naam      : " . setting('mail_van_naam', '-') . "\n";
echo "APP_ENV/DEBUG      : " . config('app.env') . ' / ' . (config('app.debug') ? 'true' : 'false') . "\n\n";

echo "AANTAL MAILTAKEN PER SOORT EN STATUS\n" . str_repeat('-', 60) . "\n";
foreach (\App\Models\MailTaak::selectRaw('soort, status, count(*) as n, max(updated_at) as laatst')->groupBy('soort', 'status')->orderBy('soort')->get() as $r) {
    printf("%-18s %-12s %3d  laatst %s\n", $r->soort, $r->status, $r->n, $r->laatst);
}
$limiet = isset($_GET['alles']) ? 200 : 15;
echo "\nLAATSTE $limiet MAILTAKEN" . (isset($_GET['soort']) ? " (soort " . preg_replace('/[^a-z_]/', '', $_GET['soort']) . ")" : '') . "\n" . str_repeat('-', 60) . "\n";
$q = \App\Models\MailTaak::orderByDesc('id')->limit($limiet);
if (isset($_GET['soort'])) $q->where('soort', preg_replace('/[^a-z_]/', '', $_GET['soort']));
foreach ($q->get() as $t) {
    printf("#%-4d %-19s %-12s %-16s test=%s aan=%s\n      %s%s\n", $t->id, $t->updated_at?->format('d-m H:i:s'), $t->status, $t->soort, $t->test_modus ? 'ja' : 'nee',
        json_encode($t->ontvangers, JSON_UNESCAPED_UNICODE), mb_substr((string) $t->onderwerp, 0, 90), $t->fout ? "\n      FOUT: " . mb_substr($t->fout, 0, 300) : '');
}

$test = trim((string) ($_GET['test'] ?? ''));
if ($test !== '' && filter_var($test, FILTER_VALIDATE_EMAIL)) {
    echo "\nTESTMAIL naar $test via mailer '$mailer' …\n";
    try {
        \Illuminate\Support\Facades\Mail::raw("Testmail van de Spoedverhuur-app (" . date('d-m-Y H:i:s') . ").\nAfzender: " . config('mail.from.address') . "\nMailer: $mailer / " . config("mail.mailers.$mailer.host"), function ($m) use ($test) {
            $m->to($test)->subject('[Spoedverhuur] testmail ' . date('H:i:s'));
        });
        echo "→ Verstuurd zonder fout (controleer de inbox én spam/quarantaine).\n";
    } catch (\Throwable $e) {
        echo "→ FOUT: " . get_class($e) . ": " . $e->getMessage() . "\n";
    }
}
