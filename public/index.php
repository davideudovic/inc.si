<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

use App\Core\Config;
use App\Core\Router;
use App\Core\Session;
use App\Http\Controllers as C;

Config::load(BASE_PATH . '/config/config.php');
ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
error_reporting(E_ALL);
App\Core\ClientIp::fromCloudflare(); // real visitor IP behind Cloudflare (before anything reads REMOTE_ADDR)
try { // Settings → IPs → Blacklisted IPs: no access at all (site, admin, API)
    if (App\Core\IpRules::isBlocked()) App\Core\IpRules::deny();
} catch (Throwable) { // database not reachable: never block on an error
}

// Baseline security headers for every response (admin screens add a strict CSP on top).
// HSTS: browsers use only HTTPS for a year (not for subdomains: webinar.inc.si is a separate service).
if (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    header('Strict-Transport-Security: max-age=31536000');
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');

$a = Config::get('app.admin_path');
$r = new Router();

// ---- Admin: auth ------------------------------------------------------------
$r->get("{$a}/",        fn() => (new C\AdminAuthController())->index());
$r->post("{$a}/login",  fn() => (new C\AdminAuthController())->login());
$r->post("{$a}/logout", fn() => (new C\AdminAuthController())->logout());
$r->get("{$a}/link",                    fn() => (new C\AdminAuthController())->link());
$r->get("{$a}/unlock",                  fn() => (new C\AdminAuthController())->unlock());
$r->post("{$a}/users/{id}/unlock",      fn($id) => (new C\UserController())->unlock((int) $id));
$r->get("{$a}/session",         fn() => (new C\SessionController())->status());
$r->post("{$a}/session/extend", fn() => (new C\SessionController())->extend());

// ---- Admin: sections (GET pages end with "/", POST actions don't) -----------
$r->post("{$a}/market/refresh", fn() => (new C\DashboardController())->refreshMarket());
$r->get("{$a}/data/",                 fn() => (new C\DataController())->index());
$r->get("{$a}/data/{id}/edit/",       fn($id) => (new C\DataController())->edit((int) $id));
$r->post("{$a}/data/refresh",          fn() => (new C\DataController())->refresh());
$r->post("{$a}/data/{id}/save",       fn($id) => (new C\DataController())->save((int) $id));
$r->get("{$a}/content/",              fn() => (new C\ContentController())->index());
$r->get("{$a}/content/new/",          fn() => (new C\ContentController())->create());
$r->get("{$a}/content/{id}/edit/",    fn($id) => (new C\ContentController())->edit($id));
$r->post("{$a}/content/preview",     fn() => (new C\ContentController())->preview());
$r->post("{$a}/content/save",         fn() => (new C\ContentController())->save());
$r->post("{$a}/content/{id}/delete",  fn($id) => (new C\ContentController())->delete($id));
$r->post("{$a}/content/{id}/js-approve", fn($id) => (new C\ContentController())->reviewJs((int) $id, true));
$r->post("{$a}/content/{id}/js-reject",  fn($id) => (new C\ContentController())->reviewJs((int) $id, false));
$r->post("{$a}/content/{id}/changes-approve", fn($id) => (new C\ContentController())->reviewChanges((int) $id, true));
$r->post("{$a}/content/{id}/changes-reject",  fn($id) => (new C\ContentController())->reviewChanges((int) $id, false));

$r->get("{$a}/templates/",             fn() => (new C\TemplateController())->index());
$r->get("{$a}/templates/new/",         fn() => (new C\TemplateController())->create());
$r->get("{$a}/templates/{id}/edit/",   fn($id) => (new C\TemplateController())->edit($id));
$r->post("{$a}/templates/save",        fn() => (new C\TemplateController())->save());
$r->post("{$a}/templates/{id}/delete", fn($id) => (new C\TemplateController())->delete($id));

$r->get("{$a}/categories/",             fn() => (new C\CategoryController())->index());
$r->get("{$a}/categories/new/",         fn() => (new C\CategoryController())->create());
$r->get("{$a}/categories/{id}/edit/",   fn($id) => (new C\CategoryController())->edit($id));
$r->post("{$a}/categories/save",        fn() => (new C\CategoryController())->save());
$r->post("{$a}/categories/{id}/delete", fn($id) => (new C\CategoryController())->delete($id));

$r->get("{$a}/media/",              fn() => (new C\MediaController())->index());
$r->get("{$a}/media/picker.json",   fn() => (new C\MediaController())->picker());
$r->get("{$a}/media/icons/",        fn() => (new C\MediaController())->icons());
$r->get("{$a}/media/icons.json",    fn() => (new C\MediaController())->iconsData());
$r->get("{$a}/media/{id}/",         fn($id) => (new C\MediaController())->show($id));
$r->post("{$a}/media/upload",       fn() => (new C\MediaController())->upload());
$r->post("{$a}/media/bulk",         fn() => (new C\MediaController())->bulk());
$r->get("{$a}/media/categories/",   fn() => (new C\MediaController())->categories());
$r->post("{$a}/media/categories/save", fn() => (new C\MediaController())->saveCategory());
$r->post("{$a}/media/categories/{id}/delete", fn($id) => (new C\MediaController())->deleteCategory($id));
$r->post("{$a}/media/{id}/update",  fn($id) => (new C\MediaController())->update($id));
$r->post("{$a}/media/{id}/replace", fn($id) => (new C\MediaController())->replace($id));
$r->post("{$a}/media/{id}/delete",  fn($id) => (new C\MediaController())->delete($id));

$r->get("{$a}/404/",                         fn() => (new C\NotFoundController())->index());
$r->post("{$a}/404/log",                     fn() => (new C\NotFoundController())->logAction());
$r->get("{$a}/404/{id}/hits",                fn($id) => (new C\NotFoundController())->hits((int) $id));
$r->post("{$a}/404/blacklist",               fn() => (new C\NotFoundController())->blacklist());
$r->post("{$a}/404/redirects/save",          fn() => (new C\NotFoundController())->saveRedirect());
$r->post("{$a}/404/redirects/{id}/delete",   fn($id) => (new C\NotFoundController())->deleteRedirect($id));

$r->get("{$a}/forms/",                       fn() => (new C\FormsController())->index());
$r->get("{$a}/forms/export.csv",             fn() => (new C\FormsController())->export());
$r->post("{$a}/forms/bulk",                  fn() => (new C\FormsController())->bulk());
$r->get("{$a}/forms/forms/",                 fn() => (new C\FormsController())->forms());
$r->get("{$a}/forms/forms/{id}/",            fn($id) => (new C\FormsController())->editForm((int) $id));
$r->post("{$a}/forms/forms/{id}/save",       fn($id) => (new C\FormsController())->saveForm((int) $id));
$r->get("{$a}/forms/settings/",              fn() => (new C\FormsController())->settings());
$r->post("{$a}/forms/settings/save",         fn() => (new C\FormsController())->saveSettings());
$r->get("{$a}/forms/{id}/",                  fn($id) => (new C\FormsController())->show((int) $id));
$r->post("{$a}/forms/{id}/delete",           fn($id) => (new C\FormsController())->delete((int) $id));

$r->get("{$a}/api/",                     fn() => (new C\ApiAdminController())->index());
$r->post("{$a}/api/keys/create",         fn() => (new C\ApiAdminController())->create());
$r->get("{$a}/api/keys/{id}/permanent/", fn($id) => (new C\ApiAdminController())->confirmPermanent((int) $id));
$r->get("{$a}/api/keys/{id}/permissions/", fn($id) => (new C\ApiAdminController())->permissions((int) $id));
$r->post("{$a}/api/keys/{id}/permissions", fn($id) => (new C\ApiAdminController())->savePermissions((int) $id));
foreach (['extend', 'permanent', 'limit', 'revoke', 'publish-on', 'publish-off'] as $act) {
    $r->post("{$a}/api/keys/{id}/{$act}", fn($id) => (new C\ApiAdminController())->keyAction((int) $id, $act));
}
$r->get("{$a}/api/log/",                 fn() => (new C\ApiAdminController())->log());
$r->post("{$a}/api/log/{id}/restore",    fn($id) => (new C\ApiAdminController())->restore((int) $id));
$r->get("{$a}/api/instructions/",        fn() => (new C\ApiAdminController())->instructions());
$r->get("{$a}/api/connect/",             fn() => (new C\ApiAdminController())->connect());
$r->post("{$a}/api/connect/disconnect",  fn() => (new C\ApiAdminController())->disconnect());
$r->post("{$a}/api/instructions/save",   fn() => (new C\ApiAdminController())->saveInstructions());
$r->get("{$a}/design/",            fn() => (new C\DesignController())->index());
$r->get("{$a}/design/system.html", fn() => (new C\DesignController())->raw());
$r->get("{$a}/design/download",    fn() => (new C\DesignController())->download());

$r->get("{$a}/account/",                fn() => (new C\AccountController())->index());
$r->post("{$a}/account/profile",        fn() => (new C\AccountController())->saveProfile());
$r->post("{$a}/account/password",       fn() => (new C\AccountController())->changePassword());
$r->post("{$a}/account/sign-out-others", fn() => (new C\AccountController())->signOutOthers());
$r->get("{$a}/users/",             fn() => (new C\UserController())->index());
$r->get("{$a}/users/new/",         fn() => (new C\UserController())->create());
$r->get("{$a}/users/{id}/edit/",   fn($id) => (new C\UserController())->edit($id));
$r->post("{$a}/users/save",        fn() => (new C\UserController())->save());
$r->post("{$a}/users/{id}/login-link", fn($id) => (new C\UserController())->loginLink((int) $id));
$r->get("{$a}/users/{id}/delete/",  fn($id) => (new C\UserController())->confirmDelete($id));
$r->post("{$a}/users/{id}/delete", fn($id) => (new C\UserController())->delete($id));

$r->get("{$a}/settings/",      fn() => (new C\SettingsController())->index());
$r->post("{$a}/settings/save", fn() => (new C\SettingsController())->save());
$r->post("{$a}/settings/test-email", fn() => (new C\SettingsController())->testEmail());

// ---- Own statistics: the page script reports views and time on page ----
$r->post('/stats/hit',  fn() => (new C\StatsBeaconController())->hit());
$r->post('/stats/time', fn() => (new C\StatsBeaconController())->time());
$r->post('/stats/vote', fn() => (new C\StatsBeaconController())->vote());
$r->get("{$a}/stats/",  fn() => (new C\StatsController())->index());
$r->get("{$a}/stats/active.json", fn() => (new C\StatsController())->active());
$r->get("{$a}/stats/visitors/", fn() => (new C\StatsController())->visitors());
$r->get("{$a}/stats/searches/", fn() => (new C\StatsController())->searches());

// ---- MCP connector for Claude.ai / ChatGPT (OAuth binds the connection to an API key) ----
$mcp = fn() => (new C\McpController())->handle();
$r->post('/mcp', $mcp); $r->get('/mcp', $mcp); $r->delete('/mcp', $mcp);
$r->get('/.well-known/oauth-protected-resource',     fn() => (new C\OAuthController())->resource());
$r->get('/.well-known/oauth-protected-resource/mcp', fn() => (new C\OAuthController())->resource());
$r->get('/.well-known/oauth-authorization-server',   fn() => (new C\OAuthController())->metadata());
$r->get('/.well-known/openid-configuration',         fn() => (new C\OAuthController())->metadata());
$r->post('/oauth/register',  fn() => (new C\OAuthController())->register());
$r->get('/oauth/authorize',  fn() => (new C\OAuthController())->authorize());
$r->post('/oauth/authorize', fn() => (new C\OAuthController())->authorize());
$r->post('/oauth/token',     fn() => (new C\OAuthController())->token());

// ---- API for AI assistants (keys: Admin → API; docs: GET /api/v1/instructions) ----
$api = fn(string $action) => fn($id = null) => (new C\ApiController())->handle($action, $id);
$r->get('/api/v1',                 $api('index'));
$r->get('/api/v1/openapi.json',    $api('openapi'));
$r->get('/api/v1/instructions',    $api('instructions'));
$r->get('/api/v1/categories',      $api('categories'));
$r->get('/api/v1/authors',         $api('authors'));
$r->get('/api/v1/elements',        $api('elements'));
$r->get('/api/v1/icons',           $api('icons'));
$r->get('/api/v1/content',         $api('content'));
$r->post('/api/v1/content',        $api('content'));
$r->get('/api/v1/content/{id}',    $api('content.one'));
$r->patch('/api/v1/content/{id}',  $api('content.one'));
$r->post('/api/v1/content/{id}',   $api('content.one'));
$r->get('/api/v1/media',           $api('media'));
$r->post('/api/v1/media',          $api('media'));
$r->get('/api/v1/media/{id}',      $api('media.one'));
$r->patch('/api/v1/media/{id}',    $api('media.one'));
$r->post('/api/v1/media/{id}',     $api('media.one'));
$r->get('/api/v1/forms',           $api('forms'));

// ---- Public site -------------------------------------------------------------
$r->post('/obrazec', fn() => (new C\FormController())->submit());
$r->get('/odjava',   fn() => (new C\FormController())->unsubscribe());   // unsubscribe link ({odjava}) in thank-you e-mails
$r->post('/odjava',  fn() => (new C\FormController())->unsubscribe());
$r->get('/robots.txt',  fn() => (new C\SeoController())->robots());   // Settings → SEO
$r->get('/sitemap.xml', fn() => (new C\SeoController())->sitemap());
$r->get('/.well-known/security.txt', fn() => (new C\SeoController())->securityTxt()); // RFC 9116, Settings → SEO
$r->get('/security.txt',             fn() => (new C\SeoController())->securityTxt());
$r->get('/llms.txt',    fn() => (new C\SeoController())->llmsTxt());  // site summary for AI assistants (llmstxt.org)
// Everything else: published content -> redirects -> logged 404.
$r->fallback(fn(string $method, string $path) => (new C\SiteController())->handle($method, $path));

$r->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
