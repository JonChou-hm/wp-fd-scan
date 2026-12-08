<?php

namespace SoftminalCache\App\Http;

use SoftminalCache\Framework\Http\Routing\Route;
use SoftminalCache\App\Http\Controllers\AiController;
use SoftminalCache\App\Http\Controllers\AuditController;
use SoftminalCache\App\Http\Controllers\CacheController;
use SoftminalCache\App\Http\Controllers\ProfileController;
use SoftminalCache\App\Http\Controllers\DatabaseCleanupController;
use SoftminalCache\App\Http\Controllers\ImportController;
use SoftminalCache\App\Http\Controllers\McpController;
use SoftminalCache\App\Http\Controllers\OAuthController;
use SoftminalCache\App\Http\Controllers\DiagnosticsController;
use SoftminalCache\App\Http\Controllers\CriticalCssController;
use SoftminalCache\App\Http\Controllers\EdgeController;
use SoftminalCache\App\Http\Controllers\FeedbackController;
use SoftminalCache\App\Http\Controllers\ObjectCacheController;
use SoftminalCache\App\Http\Controllers\PageSpeedController;
use SoftminalCache\App\Http\Controllers\DatabaseInsightsController;
use SoftminalCache\App\Http\Controllers\ToolsController;

if (!defined('ABSPATH')) {
    exit;
}

// Routes are registered under the SOFTMINAL_CACHE_API_NAMESPACE REST namespace.
// Everything here changes or reveals site configuration, so it is admin-only (except /mcp, below).

Route::middleware(['can:manage_options'])->group(function () {
    Route::get('/status',    [CacheController::class, 'status'])->name('cache.status');
    Route::post('/settings', [CacheController::class, 'saveSettings'])->name('cache.settings');
    Route::post('/safe-mode', [CacheController::class, 'safeMode'])->name('cache.safe-mode');
    Route::post('/preload',   [CacheController::class, 'preload'])->name('cache.preload');
    Route::post('/images/audit', [CacheController::class, 'imagesAudit'])->name('cache.images.audit');
    Route::post('/images/bulk', [CacheController::class, 'imagesBulk'])->name('cache.images.bulk');
    Route::post('/images/compress', [CacheController::class, 'imagesCompress'])->name('cache.images.compress');
    Route::post('/check/start',  [CacheController::class, 'checkStart'])->name('cache.check.start');
    Route::post('/check/finish', [CacheController::class, 'checkFinish'])->name('cache.check.finish');
    Route::post('/undo',     [CacheController::class, 'undo'])->name('cache.undo');
    Route::post('/review', [CacheController::class, 'review'])->name('cache.review');
    Route::post('/cdn/test', [CacheController::class, 'cdnTest'])->name('cache.cdn.test');
    Route::post('/static/check', [CacheController::class, 'staticCheck'])->name('cache.static.check');
    Route::post('/edge/cloudflare/connect', [EdgeController::class, 'connect'])->name('edge.cloudflare.connect');
    Route::post('/edge/cloudflare/disconnect', [EdgeController::class, 'disconnect'])->name('edge.cloudflare.disconnect');
    Route::post('/edge/bunny/connect', [EdgeController::class, 'bunnyConnect'])->name('edge.bunny.connect');
    Route::post('/edge/bunny/disconnect', [EdgeController::class, 'bunnyDisconnect'])->name('edge.bunny.disconnect');
    Route::post('/edge/settings', [EdgeController::class, 'save'])->name('edge.settings');
    Route::post('/edge/purge', [EdgeController::class, 'purge'])->name('edge.purge');
    Route::post('/object-cache/settings', [ObjectCacheController::class, 'save'])->name('object-cache.settings');
    Route::post('/object-cache/enable', [ObjectCacheController::class, 'enable'])->name('object-cache.enable');
    Route::post('/object-cache/disable', [ObjectCacheController::class, 'disable'])->name('object-cache.disable');
    Route::post('/object-cache/test', [ObjectCacheController::class, 'test'])->name('object-cache.test');
    Route::post('/object-cache/flush', [ObjectCacheController::class, 'flush'])->name('object-cache.flush');
    Route::post('/css/start', [CriticalCssController::class, 'start'])->name('css.start');
    Route::post('/css/save', [CriticalCssController::class, 'save'])->name('css.save');
    Route::post('/css/finish', [CriticalCssController::class, 'finish'])->name('css.finish');
    Route::post('/css/clear', [CriticalCssController::class, 'clear'])->name('css.clear');
    Route::post('/exclusions/preview', [CacheController::class, 'previewExclusions'])->name('cache.exclusions.preview');
    Route::get('/database/insights', [DatabaseInsightsController::class, 'insights'])->name('database.insights');
    Route::post('/database/autoload', [DatabaseInsightsController::class, 'stopAutoload'])->name('database.autoload');
    Route::post('/database/task', [DatabaseInsightsController::class, 'runTask'])->name('database.task');
    Route::get('/tools/history', [ToolsController::class, 'history'])->name('tools.history');
    Route::post('/tools/restore', [ToolsController::class, 'restore'])->name('tools.restore');
    Route::get('/tools/export', [ToolsController::class, 'export'])->name('tools.export');
    Route::post('/tools/import', [ToolsController::class, 'import'])->name('tools.import');
    Route::post('/tools/reset', [ToolsController::class, 'reset'])->name('tools.reset');
    Route::get('/tools/admin-bar', [ToolsController::class, 'adminBarRoles'])->name('tools.admin-bar.get');
    Route::post('/tools/admin-bar', [ToolsController::class, 'adminBar'])->name('tools.admin-bar');
    Route::get('/import/sources', [ImportController::class, 'sources'])->name('import.sources');
    Route::post('/import/run', [ImportController::class, 'run'])->name('import.run');
    Route::post('/import/dismiss', [ImportController::class, 'dismiss'])->name('import.dismiss');
    Route::get('/debug/log', [DiagnosticsController::class, 'log'])->name('debug.log');
    Route::post('/debug/switch', [DiagnosticsController::class, 'logSwitch'])->name('debug.switch');
    Route::get('/debug/download', [DiagnosticsController::class, 'logDownload'])->name('debug.download');
    Route::get('/audit', [AuditController::class, 'state'])->name('audit.state');
    Route::post('/audit/start', [AuditController::class, 'start'])->name('audit.start');
    Route::post('/audit/finish', [AuditController::class, 'finish'])->name('audit.finish');
    Route::post('/audit/dismiss', [AuditController::class, 'dismiss'])->name('audit.dismiss');
    Route::get('/pagespeed', [PageSpeedController::class, 'state'])->name('pagespeed.state');
    Route::post('/pagespeed/run', [PageSpeedController::class, 'run'])->name('pagespeed.run');
    Route::post('/pagespeed/key', [PageSpeedController::class, 'key'])->name('pagespeed.key');
    Route::get('/profiles', [ProfileController::class, 'index'])->name('profiles.index');
    Route::post('/profiles/switch', [ProfileController::class, 'switchProfile'])->name('profiles.switch');
    Route::get('/profiles/export', [ProfileController::class, 'export'])->name('profiles.export');
    Route::post('/profiles/import', [ProfileController::class, 'import'])->name('profiles.import');
    Route::post('/purge',    [CacheController::class, 'purge'])->name('cache.purge');
    Route::post('/test',     [CacheController::class, 'test'])->name('cache.test');
    Route::get('/database/cleanup',      [DatabaseCleanupController::class, 'state'])->name('database.state');
    Route::post('/database/settings',    [DatabaseCleanupController::class, 'settings'])->name('database.settings');
    Route::post('/database/cleanup/run', [DatabaseCleanupController::class, 'run'])->name('database.run');
    Route::post('/database/tables',      [DatabaseCleanupController::class, 'tables'])->name('database.tables');
    Route::get('/ai', [AiController::class, 'state'])->name('ai.state');
    Route::post('/ai/settings', [AiController::class, 'settings'])->name('ai.settings');
    Route::post('/ai/tokens', [AiController::class, 'create'])->name('ai.tokens.create');
    Route::post('/ai/tokens/revoke', [AiController::class, 'revoke'])->name('ai.tokens.revoke');
    // The owner's decision on an AI request; AiController also requires the browser session (REST nonce).
    Route::post('/ai/approvals/approve', [AiController::class, 'approve'])->name('ai.approvals.approve');
    Route::post('/ai/approvals/deny', [AiController::class, 'deny'])->name('ai.approvals.deny');
});

// The deactivation survey on the Plugins screen: whoever may deactivate plugins may send it.
Route::middleware(['can:activate_plugins'])->group(function () {
    Route::post('/feedback/deactivation', [FeedbackController::class, 'deactivation'])->name('feedback.deactivation');
});

// AI access (MCP). Public at the WordPress level on purpose: the login cookie is never used here.
// McpController checks the Bearer token itself and then runs the call as the admin who made the token.
Route::middleware(['public'])->group(function () {
    Route::post('/mcp', [McpController::class, 'handle'])->name('ai.mcp');
    Route::get('/mcp', [McpController::class, 'notAllowed'])->name('ai.mcp.get');
    Route::delete('/mcp', [McpController::class, 'notAllowed'])->name('ai.mcp.delete');

    // Sign-in for apps that only take an address (OAuth 2.1; app/Ai/OAuth). No login cookie is used:
    // the owner decides on the consent page in wp-admin. Closed by the kill switch, http and plain permalinks.
    Route::get('/oauth/protected-resource', [OAuthController::class, 'resourceMetadata'])->name('ai.oauth.resource');
    Route::get('/oauth/\.well-known/oauth-authorization-server', [OAuthController::class, 'serverMetadata'])->name('ai.oauth.server');
    Route::get('/oauth/\.well-known/openid-configuration', [OAuthController::class, 'openIdMetadata'])->name('ai.oauth.openid');
    Route::get('/oauth/jwks', [OAuthController::class, 'jwks'])->name('ai.oauth.jwks');
    Route::post('/oauth/register', [OAuthController::class, 'register'])->name('ai.oauth.register');
    Route::get('/oauth/authorize', [OAuthController::class, 'authorize'])->name('ai.oauth.authorize');
    Route::post('/oauth/token', [OAuthController::class, 'token'])->name('ai.oauth.token');
    Route::post('/oauth/revoke', [OAuthController::class, 'revoke'])->name('ai.oauth.revoke');
});
