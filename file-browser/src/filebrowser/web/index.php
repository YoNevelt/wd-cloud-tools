<?php
// File Browser - the page. Inside the dashboard (Apps -> File Browser -> Configure) it is loaded into the app
// pane and page_load() starts it; opened directly (/apps/filebrowser/) it is a page of its own with a sign-in
// form, for NAS users who cannot use the dashboard.
ini_set('display_errors', '0');
require __DIR__ . '/lib.php';
// PHP may still have older copies of these files in its cache right after an update: then drop them
if (!defined('FB_BUILD') || FB_BUILD !== 3) {
    if (function_exists('opcache_invalidate')) foreach (glob(__DIR__ . '/*.php') ?: array() as $f) @opcache_invalidate($f, true);
    header('Cache-Control: no-store');
    echo '<div style="font:14px Arial;padding:20px">The File Browser was just updated. Please reload the page.</div>';
    exit;
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$fragment = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
if (!$fragment) {
    header('X-Frame-Options: SAMEORIGIN');
    $nas = gethostname();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . FB_NAME . ' - ' . htmlspecialchars($nas ?: 'NAS', ENT_QUOTES, 'UTF-8') . '</title>'
        . '<link rel="icon" href="/apps/filebrowser/filebrowser.png"></head><body style="margin:0;background:#fff">';
}
?>
<style type="text/css">
#fbx, #fbx-signin { font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 13px; color: #2b3135; box-sizing: border-box; }
#fbx *, #fbx-signin *, #fbx-modal * { box-sizing: border-box; }
#fbx button, #fbx-modal button, #fbx-signin button, #fbx input, #fbx-modal input, #fbx-modal select, #fbx-modal textarea, #fbx-signin input { font: inherit; color: inherit; }
#fbx { display: flex; flex-direction: column; gap: 10px; background: #fff; }
#fbx.fbx-docked { height: max(520px, calc(100vh - 230px)); }
#fbx.fbx-standalone.fbx-docked { height: 100vh; padding: 14px 18px; }
#fbx.fbx-full { position: fixed; inset: 0; z-index: 100000; padding: 10px 14px; height: auto; }
#fbx.fbx-floating { position: fixed; z-index: 100000; padding: 0 10px 10px; border: 1px solid #9fb0bb; border-radius: 4px; box-shadow: 0 12px 40px rgba(20, 40, 55, .3); }
#fbx .fbx-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
#fbx.fbx-floating .fbx-head { margin: 0 -10px; padding: 6px 10px; background: #e9eef1; border-bottom: 1px solid #c9d2d8; cursor: move; user-select: none; }
#fbx .fbx-title { font-size: 22px; font-weight: 400; margin: 0 auto 0 0; }
#fbx.fbx-floating .fbx-title, #fbx.fbx-full .fbx-title { font-size: 16px; }
#fbx .fbx-title small { font-size: 12px; color: #5f6b73; margin-left: 8px; }
#fbx .fbx-user { position: relative; display: flex; align-items: center; gap: 8px; background: #f2f5f7; border: 1px solid #dde3e7; border-radius: 16px; padding: 3px 4px 3px 12px; }
#fbx .fbx-user.fbx-as { background: #fff3e0; border-color: #f0b46a; }
#fbx .fbx-badge { color: #fff; border-radius: 10px; padding: 1px 8px; font-size: 11px; background: #5f6b73; }
#fbx .fbx-badge.fbx-admin { background: #0067a6; }
#fbx .fbx-user.fbx-as .fbx-badge { background: #b35c00; }
#fbx .fbx-userbtn { display: flex; align-items: center; gap: 8px; border: 0; background: none; padding: 0; cursor: pointer; }
#fbx .fbx-userbtn:disabled { cursor: default; color: inherit; }
#fbx .fbx-menu { position: absolute; right: 0; top: calc(100% + 4px); z-index: 20; min-width: 300px; max-height: 60vh; overflow: auto; background: #fff; border: 1px solid #c9d2d8; border-radius: 4px; box-shadow: 0 8px 24px rgba(20, 40, 55, .2); padding: 4px 0; }
#fbx .fbx-menu .fbx-mh { padding: 6px 12px; color: #5f6b73; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; }
#fbx .fbx-menu button { display: flex; align-items: center; gap: 10px; width: 100%; border: 0; background: none; padding: 7px 12px; text-align: left; cursor: pointer; }
#fbx .fbx-menu button:hover, #fbx .fbx-menu button:focus { background: #f2f6f8; outline: none; }
#fbx .fbx-menu button b { min-width: 90px; }
#fbx .fbx-menu button small { color: #5f6b73; flex: 1; }
#fbx .fbx-menu button i { width: 14px; font-style: normal; color: #0067a6; }
#fbx .fbx-linkbtn { border: 0; background: none; color: #0067a6; cursor: pointer; padding: 2px 6px; }
#fbx .fbx-seg { display: flex; border: 1px solid #c9d2d8; border-radius: 3px; overflow: hidden; }
#fbx .fbx-seg button { display: flex; align-items: center; gap: 6px; height: 28px; padding: 0 10px; border: 0; border-left: 1px solid #c9d2d8; background: #fff; cursor: pointer; }
#fbx .fbx-seg button:first-child { border-left: 0; }
#fbx .fbx-seg button[aria-pressed="true"] { background: #0067a6; color: #fff; }
#fbx .fbx-body { flex: 1; min-height: 0; display: flex; gap: 12px; }
#fbx .fbx-locs { flex: 0 0 max(210px, calc(var(--fbx-fs, 13px) * 15)); border: 1px solid #dde3e7; border-radius: 3px; padding: 6px 0; overflow-y: auto; }
#fbx .fbx-locs h3 { margin: 2px 12px 6px; color: #5f6b73; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; }
#fbx .fbx-loc { display: flex; align-items: center; gap: 8px; width: 100%; border: 0; border-left: 3px solid transparent; background: transparent; padding: 7px 10px; text-align: left; cursor: pointer; }
#fbx .fbx-loc:hover { background: #f2f6f8; }
#fbx .fbx-loc.fbx-on { background: #e3f1fb; border-left-color: #0067a6; color: #004d7d; }
#fbx .fbx-loc span, #fbx .fbx-loc small { font-family: var(--fbx-ff) !important; font-style: var(--fbx-fst); }
#fbx .fbx-loc span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: var(--fbx-fs, 13px); font-weight: var(--fbx-fw, 400); }
#fbx .fbx-loc small { display: block; color: #5f6b73; font-size: .82em; font-weight: 400; }
#fbx .fbx-loc svg { width: var(--fbx-ico, 18px); height: var(--fbx-ico, 18px); flex: none; }
#fbx .fbx-panel { flex: 1; min-width: 0; display: flex; flex-direction: column; border: 1px solid #c9d2d8; border-radius: 3px; outline: none; position: relative; }
#fbx .fbx-panel:focus-within { border-color: #7fb3d5; }
#fbx .fbx-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 7px; border-bottom: 1px solid #dde3e7; background: #f7f9fa; }
#fbx .fbx-ib { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #c9d2d8; background: #fff; border-radius: 3px; cursor: pointer; padding: 0; }
#fbx .fbx-ib:disabled { opacity: .4; cursor: default; }
#fbx .fbx-tbtn { height: 30px; border: 1px solid #c9d2d8; background: #fff; border-radius: 3px; padding: 0 10px; cursor: pointer; }
#fbx .fbx-tbtn[aria-pressed="true"] { background: #0067a6; color: #fff; border-color: #0067a6; }
#fbx .fbx-path { flex: 1 1 240px; min-width: 0; height: 30px; display: flex; align-items: center; gap: 2px; border: 1px solid #c9d2d8; background: #fff; border-radius: 3px; padding: 0 8px; overflow: hidden; white-space: nowrap; }
#fbx .fbx-path button { border: 0; background: none; color: #0067a6; cursor: pointer; padding: 2px 3px; }
#fbx .fbx-path .fbx-real { margin-left: auto; padding-left: 10px; color: #5f6b73; font-family: Consolas, monospace; font-size: 12px; overflow: hidden; text-overflow: ellipsis; }
#fbx .fbx-filter { height: 30px; width: 150px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 8px; }
#fbx .fbx-note { padding: 6px 12px; background: #fff7e6; border-bottom: 1px solid #f0dcb0; color: #7a5200; font-size: 12px; }
#fbx .fbx-list { flex: 1; min-height: 120px; overflow: auto; position: relative; }
#fbx .fbx-grid { display: grid; grid-template-columns: var(--fbx-cols); min-width: max-content; }
#fbx .fbx-grid.fbx-fit { min-width: 0; }
#fbx .fbx-grid.fbx-fit .fbx-rs { display: none; }
#fbx .fbx-th { position: sticky; top: 0; z-index: 2; background: #eef2f4; border-bottom: 1px solid #c9d2d8; }
#fbx .fbx-th button { position: relative; width: 100%; height: 30px; border: 0; background: transparent; padding: 0 8px; text-align: left; font-weight: 600; color: #3d474d; cursor: pointer; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
#fbx .fbx-th button.fbx-r { text-align: right; }
#fbx .fbx-th .fbx-rs { position: absolute; top: 0; right: -3px; width: 7px; height: 30px; cursor: col-resize; z-index: 3; }
#fbx .fbx-row { cursor: default; }
#fbx .fbx-row > div { display: flex; align-items: center; padding: 0 8px; height: var(--fbx-rowh); border-bottom: 1px solid #eef1f3; white-space: nowrap; overflow: hidden; }
#fbx .fbx-row > div.fbx-r { justify-content: flex-end; font-variant-numeric: tabular-nums; }
#fbx .fbx-row > div.fbx-c { justify-content: center; padding: 0; }
#fbx .fbx-row > div.fbx-mono { font-family: Consolas, monospace; font-size: 12px; }
#fbx .fbx-row.fbx-tick > div { background: #e3f1fb; }
#fbx .fbx-row.fbx-cur > div { box-shadow: inset 0 1px 0 #0067a6, inset 0 -1px 0 #0067a6; }
#fbx .fbx-row.fbx-cur > div:first-child { box-shadow: inset 2px 1px 0 #0067a6, inset 0 -1px 0 #0067a6; }
#fbx .fbx-row.fbx-dot { color: #6b7a84; }
#fbx .fbx-row > div, #fbx .fbx-row > div span { font-family: var(--fbx-ff) !important; font-size: var(--fbx-fs); font-weight: var(--fbx-fw); font-style: var(--fbx-fst); }
#fbx .fbx-row .fbx-n { gap: 7px; }
#fbx .fbx-row svg { width: var(--fbx-ico); height: var(--fbx-ico); flex: none; }
#fbx .fbx-row input[type=checkbox] { width: var(--fbx-cb); height: var(--fbx-cb); margin: 0; }
#fbx .fbx-row .fbx-n span { overflow: hidden; text-overflow: ellipsis; }
#fbx .fbx-row.fbx-dir .fbx-n span { font-weight: 700; }
#fbx .fbx-colors .fbx-k-exe .fbx-n span, #fbx .fbx-colors .fbx-k-exe .fbx-e { color: #0b6b1d; }
#fbx .fbx-colors .fbx-k-script .fbx-n span, #fbx .fbx-colors .fbx-k-script .fbx-e { color: #3a9446; }
#fbx .fbx-colors .fbx-k-media .fbx-n span, #fbx .fbx-colors .fbx-k-media .fbx-e { color: #1f5bd0; }
#fbx .fbx-colors .fbx-k-doc .fbx-n span, #fbx .fbx-colors .fbx-k-doc .fbx-e { color: #7b3aa8; }
#fbx.fbx-shift .fbx-row.fbx-file:hover .fbx-n span, #fbx.fbx-shift .fbx-row.fbx-dir:hover .fbx-n span { color: #0067a6; text-decoration: underline; cursor: pointer; }
#fbx.fbx-shift .fbx-row:hover { cursor: pointer; }
#fbx .fbx-empty { padding: 20px; color: #5f6b73; text-align: center; }
#fbx .fbx-status { display: flex; flex-wrap: wrap; gap: 4px 14px; justify-content: space-between; padding: 5px 10px; border-top: 1px solid #dde3e7; background: #f7f9fa; color: #3d474d; font-size: 12px; }
#fbx .fbx-job { display: flex; align-items: center; gap: 8px; min-width: 0; }
#fbx .fbx-bar { width: 140px; height: 8px; background: #dde3e7; border-radius: 4px; overflow: hidden; flex: none; }
#fbx .fbx-bar i { display: block; height: 100%; background: #0067a6; }
#fbx .fbx-keys { display: flex; flex-wrap: wrap; border-top: 1px solid #c9d2d8; }
#fbx .fbx-keys button { flex: 1 1 100px; display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 36px; border: 0; border-right: 1px solid #dde3e7; background: #fff; cursor: pointer; padding: 0 6px; }
#fbx .fbx-keys button:hover:not(:disabled) { background: #f2f6f8; }
#fbx .fbx-keys button:disabled { color: #9aa5ac; cursor: default; }
#fbx .fbx-keys b { color: #0067a6; }
#fbx .fbx-keys button:disabled b, #fbx .fbx-keys button:disabled svg { color: #9aa5ac; stroke: #9aa5ac; }
#fbx .fbx-drop { position: absolute; inset: 0; z-index: 5; display: none; align-items: center; justify-content: center; background: rgba(0, 103, 166, .08); border: 2px dashed #0067a6; color: #004d7d; font-size: 16px; pointer-events: none; }
#fbx .fbx-drop.fbx-show { display: flex; }
#fbx .fbx-grip { position: absolute; right: 1px; bottom: 1px; width: 16px; height: 16px; cursor: nwse-resize; display: none; }
#fbx.fbx-floating .fbx-grip { display: block; }
#fbx .fbx-ctx { position: fixed; z-index: 100050; min-width: 230px; background: #fff; border: 1px solid #c9d2d8; border-radius: 4px; box-shadow: 0 8px 24px rgba(20, 40, 55, .22); padding: 4px 0; }
#fbx .fbx-ctx button { display: grid; grid-template-columns: 22px 1fr auto; align-items: center; gap: 10px; width: 100%; border: 0; background: none; padding: 6px 14px 6px 10px; text-align: left; cursor: pointer; }
#fbx .fbx-ctx button:hover, #fbx .fbx-ctx button:focus { background: #e3f1fb; outline: none; }
#fbx .fbx-ctx button svg { justify-self: center; }
#fbx .fbx-ctx kbd { font: inherit; font-size: 12px; color: #5f6b73; padding-left: 18px; }
#fbx .fbx-ctx hr { border: 0; border-top: 1px solid #e3e8eb; margin: 4px 0; }
#fbx .fbx-row.fbx-cutrow > div { opacity: .5; }
#fbx-modal { position: fixed; inset: 0; z-index: 100100; background: rgba(20, 30, 38, .35); display: none; align-items: center; justify-content: center; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 13px; color: #2b3135; }
#fbx-modal.fbx-show { display: flex; }
#fbx-modal .fbx-dlg { background: #fff; border: 1px solid #9fb0bb; border-radius: 4px; box-shadow: 0 12px 40px rgba(20, 40, 55, .3); width: min(560px, 94vw); max-height: 90vh; display: flex; flex-direction: column; }
#fbx-modal .fbx-dlg.fbx-wide { width: min(1100px, 96vw); height: 90vh; }
#fbx-modal .fbx-dh { display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-bottom: 1px solid #dde3e7; }
#fbx-modal .fbx-dh h2 { margin: 0; font-size: 17px; font-weight: 400; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-db { padding: 14px 16px; overflow: auto; flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 10px; }
#fbx-modal .fbx-df { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 16px; border-top: 1px solid #dde3e7; flex-wrap: wrap; }
#fbx-modal .fbx-btn { height: 32px; padding: 0 16px; border: 1px solid #c9d2d8; border-radius: 3px; background: #fff; cursor: pointer; }
#fbx-modal .fbx-btn.fbx-pri { background: #0067a6; border-color: #0067a6; color: #fff; }
#fbx-modal .fbx-btn.fbx-danger { background: #b3261e; border-color: #b3261e; color: #fff; }
#fbx-modal .fbx-btn.fbx-left { margin-right: auto; border: 0; color: #0067a6; padding: 0 4px; }
#fbx-modal input[type=text], #fbx-modal input[type=password], #fbx-modal select { height: 30px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 8px; }
#fbx-modal .fbx-field { display: grid; grid-template-columns: 150px 1fr; gap: 8px 10px; align-items: center; }
#fbx-modal .fbx-field > span { color: #5f6b73; }
#fbx-modal .fbx-hint { color: #5f6b73; font-size: 12px; }
#fbx-modal .fbx-err { color: #b3261e; }
#fbx-modal .fbx-tree { border: 1px solid #dde3e7; border-radius: 3px; height: 280px; overflow: auto; padding: 4px 0; }
#fbx-modal .fbx-tree button { display: block; width: 100%; border: 0; background: none; text-align: left; padding: 4px 8px; cursor: pointer; white-space: nowrap; }
#fbx-modal .fbx-tree button.fbx-on { background: #e3f1fb; color: #004d7d; font-weight: 600; }
#fbx-modal .fbx-tree button:disabled { color: #9aa5ac; cursor: default; }
#fbx-modal .fbx-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; }
#fbx-modal .fbx-view { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; background: #f4f6f7; }
#fbx-modal .fbx-view img, #fbx-modal .fbx-view video { max-width: 100%; max-height: 100%; }
#fbx-modal .fbx-view iframe { width: 100%; height: 100%; border: 0; background: #fff; }
#fbx-modal .fbx-view pre { margin: 0; align-self: stretch; flex: 1; overflow: auto; padding: 10px; background: #fff; font: 12px/1.45 Consolas, monospace; white-space: pre-wrap; word-break: break-word; }
#fbx-modal textarea.fbx-edit { flex: 1; width: 100%; min-height: 300px; resize: none; border: 1px solid #c9d2d8; padding: 8px; font: 12px/1.45 Consolas, monospace; tab-size: 4; }
#fbx-modal ul { margin: 0; padding-left: 20px; max-height: 200px; overflow: auto; }
#fbx-modal .fbx-info { display: grid; grid-template-columns: 130px 1fr; gap: 6px 12px; align-items: baseline; }
#fbx-modal .fbx-info > span { color: #5f6b73; }
#fbx-modal .fbx-info > div { overflow-wrap: anywhere; }
#fbx-modal .fbx-mono { font-family: Consolas, monospace; font-size: 12px; }
#fbx-modal table.fbx-rwx { border-collapse: collapse; }
#fbx-modal table.fbx-rwx th, #fbx-modal table.fbx-rwx td { padding: 3px 10px; text-align: center; font-weight: 400; }
#fbx-modal table.fbx-rwx th:first-child, #fbx-modal table.fbx-rwx td:first-child { text-align: left; color: #5f6b73; padding-left: 0; }
#fbx-modal input.fbx-oct { width: 70px; font-family: Consolas, monospace; }
#fbx-modal .fbx-switch { display: inline-flex; border: 1px solid #c9d2d8; border-radius: 3px; overflow: hidden; vertical-align: middle; }
#fbx-modal .fbx-switch button { border: 0; background: #fff; padding: 3px 12px; cursor: pointer; }
#fbx-modal .fbx-switch button[aria-pressed="true"] { background: #0067a6; color: #fff; }
#fbx-modal .fbx-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; font-weight: 600; }
#fbx-modal .fbx-sec { color: #5f6b73; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; margin-top: 4px; }
#fbx-modal .fbx-preview { border: 1px solid #dde3e7; border-radius: 3px; padding: 6px 10px; white-space: nowrap; overflow: hidden; }
#fbx-signin { max-width: 380px; margin: 12vh auto; padding: 28px; border: 1px solid #dde3e7; border-radius: 4px; display: none; flex-direction: column; gap: 12px; }
#fbx-signin.fbx-show { display: flex; }
#fbx-signin h1 { margin: 0; font-size: 22px; font-weight: 400; }
#fbx-signin label { display: flex; flex-direction: column; gap: 4px; color: #5f6b73; }
#fbx-signin input { height: 34px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 10px; color: #2b3135; }
#fbx-signin button { height: 36px; border: 0; border-radius: 3px; background: #0067a6; color: #fff; cursor: pointer; }
#fbx-signin .fbx-err { color: #b3261e; min-height: 18px; }
@media (max-width: 760px) { #fbx .fbx-locs { display: none; } #fbx .fbx-filter { width: 100px; } }
</style>

<div id="fbx-signin" role="form" aria-labelledby="fbx-signin-h">
    <h1 id="fbx-signin-h"><?php echo FB_NAME; ?></h1>
    <div style="color:#5f6b73">Sign in with your NAS user name and password, the same as for the network shares.</div>
    <label>User name <input type="text" id="fbx-su" autocomplete="username" autocapitalize="off" spellcheck="false"></label>
    <label>Password <input type="password" id="fbx-sp" autocomplete="current-password"></label>
    <div class="fbx-err" id="fbx-se" role="alert"></div>
    <button type="button" id="fbx-sb">Sign in</button>
</div>

<div id="fbx" class="fbx-docked" style="display:none" aria-label="<?php echo FB_NAME; ?>">
    <div class="fbx-head" id="fbx-head">
        <h1 class="fbx-title"><?php echo FB_NAME; ?><small>version <?php echo FB_VERSION; ?></small></h1>
        <div class="fbx-user" id="fbx-user"><button type="button" class="fbx-userbtn" id="fbx-userbtn" aria-haspopup="true" aria-expanded="false" disabled><span id="fbx-who"></span><span class="fbx-badge" id="fbx-badge"></span><span id="fbx-caret" hidden>&#9662;</span></button><button type="button" class="fbx-linkbtn" id="fbx-signout" hidden>Sign out</button><div class="fbx-menu" id="fbx-menu" hidden role="menu"></div></div>
        <div class="fbx-seg" role="group" aria-label="Window" id="fbx-modes"></div>
    </div>
    <div class="fbx-body">
        <nav class="fbx-locs" aria-label="Locations"><h3 id="fbx-locs-h">Locations</h3><div id="fbx-locs"></div></nav>
        <section class="fbx-panel" id="fbx-panel" tabindex="0" aria-label="Files">
            <div class="fbx-tools">
                <button type="button" class="fbx-ib" id="fbx-back" aria-label="Back (Alt+Left)"></button>
                <button type="button" class="fbx-ib" id="fbx-fwd" aria-label="Forward (Alt+Right)"></button>
                <button type="button" class="fbx-ib" id="fbx-up" aria-label="Up one folder (Backspace)"></button>
                <div class="fbx-path" id="fbx-path"></div>
                <input type="search" class="fbx-filter" id="fbx-filter" placeholder="Filter this folder" aria-label="Filter this folder">
                <button type="button" class="fbx-tbtn" id="fbx-hidden" aria-pressed="false">Hidden files</button>
                <button type="button" class="fbx-ib" id="fbx-refresh" aria-label="Refresh (Ctrl+R)"></button>
                <button type="button" class="fbx-ib" id="fbx-settings" aria-label="Panel settings"></button>
            </div>
            <div class="fbx-note" id="fbx-note" hidden></div>
            <div class="fbx-list" id="fbx-list"><div class="fbx-grid" id="fbx-grid"></div></div>
            <div class="fbx-status"><span id="fbx-sel"></span><span class="fbx-job" id="fbx-job"></span><span id="fbx-free"></span></div>
            <div class="fbx-keys" id="fbx-keys"></div>
            <div class="fbx-drop" id="fbx-drop">Drop files here to upload them to this folder</div>
        </section>
    </div>
    <svg class="fbx-grip" id="fbx-grip" viewBox="0 0 16 16" aria-hidden="true"><path d="M15 6L6 15M15 10L10 15M15 14L14 15" stroke="#8a959c" stroke-width="1.5"></path></svg>
    <input type="file" id="fbx-file" multiple hidden>
    <div class="fbx-ctx" id="fbx-ctx" role="menu" hidden></div>
</div>
<div id="fbx-modal" role="dialog" aria-modal="true"></div>

<script type="text/javascript">
var FBX = (function () {
    'use strict';
    var BASE = '/apps/filebrowser/';
    var CHUNK = 4 * 1048576;
    var IC = {
        back: '<path d="M15 18l-6-6 6-6"/>', fwd: '<path d="M9 18l6-6-6-6"/>', up: '<path d="M12 19V5M5 12l7-7 7 7"/>',
        refresh: '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v5h-5"/>',
        gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
        vol: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/>',
        share: '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        upload: '<path d="M12 16V4M6 10l6-6 6 6M4 20h16"/>', download: '<path d="M12 4v12M6 10l6 6 6-6M4 20h16"/>',
        dock: '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M9 4v16"/>', float: '<rect x="3" y="3" width="13" height="11" rx="1"/><path d="M8 18h11a2 2 0 0 0 2-2V8"/>',
        full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>', root: '<path d="M4 6h16v5H4zM4 13h16v5H4z"/><path d="M7 8.5h.01M7 15.5h.01"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        pencil: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
        cut: '<circle cx="6" cy="18" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8.2 15.8L19 4M15.8 15.8L5 4"/>',
        copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>',
        paste: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 11h6M9 15h4"/>',
        copyto: '<rect x="3" y="7" width="11" height="11" rx="2"/><path d="M14 12h7M18 9l3 3-3 3"/>',
        moveto: '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v3"/><path d="M3 6v12a2 2 0 0 0 2 2h7M15 17h7M19 14l3 3-3 3"/>',
        trash: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        rename: '<path d="M4 7h10M4 12h7M4 17h5"/><path d="M14 20l1-4 6-6 3 3-6 6z"/>', link: '<path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/>'
    };
    function svg(k, size, color) {
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="' + (color || 'currentColor') + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + IC[k] + '</svg>';
    }
    var FOLDER = '<svg width="16" height="16" viewBox="0 0 24 24" fill="#f3c44b" stroke="#c99a1e" stroke-width="1.5" aria-hidden="true"><path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>';
    var FILE = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6b7a84" stroke-width="1.5" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/></svg>';
    var UPROW = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5f6b73" stroke-width="2" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
    var IMG = /\.(jpe?g|png|gif|webp|bmp|ico|avif)$/i, VID = /\.(mp4|m4v|webm|ogv|mov)$/i, AUD = /\.(mp3|m4a|aac|wav|ogg|oga|opus|flac)$/i, PDF = /\.pdf$/i;

    var $ = function (id) { return document.getElementById(id); };
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    var S = {
        me: null, set: null, locs: [], loc: null, path: '', list: null, items: [], view: [], ticked: {}, cur: 0,
        sort: { k: 'name', d: 1 }, back: [], fwd: [], filter: '', standalone: false, jobs: [], uploads: null, saveT: 0, lastTouch: 0,
        as: '', chunk: CHUNK
    };

    // --- server ---------------------------------------------------------------------------------------
    function touch() {
        var now = Date.now();
        if (now - S.lastTouch < 15000) return;
        S.lastTouch = now;
        try { if (typeof restart_web_timeout === 'function' && !window.disable_click_event) restart_web_timeout(); } catch (e) {}
    }
    function api(action, data) {
        data = data || {};
        data.action = action;
        if (S.as) data.as = S.as;
        touch();
        return fetch(BASE + 'api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-FileBrowser': '1' }, body: JSON.stringify(data) })
            .then(function (r) {
                return r.text().then(function (t) {
                    try { return JSON.parse(t); } catch (e) { return { ok: false, error: 'The page could not use the answer: ' + serverText(r.status, t) + '.' }; }
                });
            }, function () { return { ok: false, error: 'The NAS did not answer.' }; })
            .then(function (r) {
                if (r && r.ok === false && /sign-in has expired/.test(r.error || '')) { showSignIn(r.error); }
                return r;
            });
    }
    function dlUrl(names, inline) {
        var q = 'loc=' + encodeURIComponent(S.loc.id) + '&path=' + encodeURIComponent(S.path);
        if (names.length === 1) q += '&name=' + encodeURIComponent(names[0]);
        else names.forEach(function (n) { q += '&names[]=' + encodeURIComponent(n); });
        return BASE + 'dl.php?' + q + (inline ? '&inline=1' : '') + (S.as ? '&as=' + encodeURIComponent(S.as) : '');
    }

    // --- formatting -----------------------------------------------------------------------------------
    function fmtSize(n, exact) {
        if (exact || (S.set && S.set.sizes === 'exact')) return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        if (n < 1024) return n + ' B';
        var u = ['KB', 'MB', 'GB', 'TB', 'PB'], i = -1;
        do { n /= 1024; i++; } while (n >= 1024 && i < u.length - 1);
        return (n >= 100 ? Math.round(n) : n.toFixed(1)) + ' ' + u[i];
    }
    function p2(n) { return (n < 10 ? '0' : '') + n; }
    function fmtDate(t) {
        var d = new Date(t * 1000), hm = p2(d.getHours()) + ':' + p2(d.getMinutes()), f = S.set ? S.set.dates : 'iso';
        if (f === 'dmy') return p2(d.getDate()) + '/' + p2(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + hm;
        if (f === 'mdy') return p2(d.getMonth() + 1) + '/' + p2(d.getDate()) + '/' + d.getFullYear() + ' ' + hm;
        if (f === 'long') return d.getDate() + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][d.getMonth()] + ' ' + d.getFullYear() + ', ' + hm;
        return d.getFullYear() + '-' + p2(d.getMonth() + 1) + '-' + p2(d.getDate()) + ' ' + hm;
    }
    function ext(it) { var i = it.n.lastIndexOf('.'); return !it.d && i > 0 ? it.n.slice(i + 1) : ''; }
    var KIND = {};
    ('exe msi com bin run elf out appimage').split(' ').forEach(function (e) { KIND[e] = 'prog'; });
    ('sh bash zsh ksh csh fish py pyw pl pm rb php lua tcl awk js mjs cjs ps1 psm1 bat cmd vbs ahk command').split(' ').forEach(function (e) { KIND[e] = 'script'; });
    ('jpg jpeg png gif webp bmp tif tiff heic heif avif svg ico psd raw cr2 cr3 nef arw dng orf rw2 ' +
        'mp4 mkv avi mov wmv m4v webm mpg mpeg ts m2ts mts 3gp flv vob ogv ' +
        'mp3 flac wav aac m4a ogg oga opus wma aif aiff alac mid midi ape').split(' ').forEach(function (e) { KIND[e] = 'media'; });
    ('txt md log csv tsv json xml yml yaml ini conf cfg nfo rtf pdf doc docx dot dotx odt ott xls xlsx xlsm ods ppt pptx odp epub mobi html htm srt sub').split(' ').forEach(function (e) { KIND[e] = 'doc'; });
    // the colour group of a file: programs (x attribute, or a Windows program), scripts, media, documents
    function kindOf(it) {
        if (it.d) return '';
        var e = ext(it).toLowerCase(), k = KIND[e];
        if (k === 'script' || k === 'media' || k === 'doc') return k;
        if (e === 'exe' || e === 'msi' || e === 'com') return 'exe';
        var x = /x/.test(it.p.charAt(3) + it.p.charAt(6) + it.p.charAt(9));
        // shares give every file the x attribute (0777), so there x only counts without an extension or for program extensions
        if (x && !it.l && (e === '' || k === 'prog')) return 'exe';
        return '';
    }

    // --- settings ---------------------------------------------------------------------------------------
    function saveSettings(now) {
        clearTimeout(S.saveT);
        S.saveT = setTimeout(function () { api('settings', { settings: S.set }); }, now ? 0 : 1500);
    }

    // --- locations and folders ----------------------------------------------------------------------------
    function locById(id) { for (var i = 0; i < S.locs.length; i++) if (S.locs[i].id === id) return S.locs[i]; return null; }
    function drawLocs() {
        $('fbx-locs-h').textContent = S.me.admin ? 'NAS' : 'Your shares';
        var h = '';
        S.locs.forEach(function (l) {
            if (l.kind === 'root' && !S.set.hidden && !(S.loc && S.loc.id === l.id)) return;
            var sub = l.kind === 'root' ? '/ · the whole system' : l.kind === 'volume' ? 'whole volume' : (l.access === 'ro' ? 'share · read only' : 'share');
            h += '<button type="button" class="fbx-loc' + (S.loc && S.loc.id === l.id ? ' fbx-on' : '') + '" data-id="' + esc(l.id) + '">' + (l.kind === 'root' ? svg('root', 16, '#5f6b73') : l.kind === 'volume' ? svg('vol', 16, '#5f6b73') : FOLDER) +
                '<span>' + esc(l.label) + '<small>' + sub + '</small></span>' + (l.access === 'ro' ? svg('lock', 13, '#5f6b73') : '') + '</button>';
        });
        $('fbx-locs').innerHTML = h || '<div class="fbx-empty">You have no shares on this NAS.</div>';
    }
    function go(locId, path, opts) {
        opts = opts || {};
        var l = locById(locId);
        if (!l) return Promise.resolve(false);
        return api('list', { loc: locId, path: path || '' }).then(function (r) {
            if (!r.ok) { if (!opts.quiet) alertBox('Cannot open this folder', r.error); return false; }
            if (!opts.nohist && S.loc && (S.loc.id !== locId || S.path !== r.list.path)) { S.back.push({ loc: S.loc.id, path: S.path, focus: curName() }); S.fwd = []; }
            var sameDir = S.loc && S.loc.id === locId && S.path === r.list.path;
            S.loc = l; S.path = r.list.path; S.list = r.list; S.items = r.list.items;
            if (!sameDir) { S.ticked = {}; S.cur = 0; if (!opts.keepFilter) { S.filter = ''; $('fbx-filter').value = ''; } }
            else { var still = {}; S.items.forEach(function (it) { if (S.ticked[it.n]) still[it.n] = 1; }); S.ticked = still; }
            S.set.last = { loc: locId, path: S.path };
            saveSettings();
            if (S.standalone) history.replaceState(null, '', '#' + encodeURIComponent(locId) + ':' + encodeURIComponent(S.path));
            drawLocs();
            render(opts.focus || (sameDir ? curName() : null));
            return true;
        });
    }
    function refresh() { return S.loc ? go(S.loc.id, S.path, { nohist: true, keepFilter: true, quiet: true }) : Promise.resolve(); }
    function goUp() {
        if (!S.path) return;
        var parts = S.path.split('/'), from = parts.pop();
        go(S.loc.id, parts.join('/'), { focus: from });
    }
    function histGo(fromStack, toStack) {
        var h = fromStack.pop();
        if (!h) return;
        toStack.push({ loc: S.loc.id, path: S.path, focus: curName() });
        go(h.loc, h.path, { nohist: true, focus: h.focus });
    }

    // --- the list ---------------------------------------------------------------------------------------
    var COLS = [
        { k: 'name', label: 'Name', w: 300, min: 120 }, { k: 'ext', label: 'Ext', w: 60 }, { k: 'size', label: 'Size', w: 100, r: true },
        { k: 'date', label: 'Modified', w: 150 }, { k: 'owner', label: 'Owner', w: 110 }, { k: 'perms', label: 'Rights', w: 100 }
    ];
    function docked() { return !S.standalone && S.set.window === 'docked'; }
    function shownCols() {
        if (docked()) return COLS.filter(function (c) { return c.k === 'name' || c.k === 'ext'; });   // the dashboard's pane is narrow
        return COLS.filter(function (c) { return c.k === 'name' || S.set.columns[c.k]; });
    }
    function fontCss(f) {
        if (!f || !f.family) return "'Segoe UI', Arial, Helvetica, sans-serif";
        return '"' + f.family + '", ' + (/mono|consol|courier|code|console|menlo|monaco/i.test(f.family) ? 'monospace' : "'Segoe UI', Arial, sans-serif");
    }
    // column widths; in the dashboard pane the name takes what is left, so nothing scrolls sideways
    function colTemplate(cols, rm, fit) {
        var tick = Math.max(36, rm.cb + 18) + 'px ';
        if (fit) return tick + cols.map(function (c) { return c.k === 'name' ? 'minmax(0, 1fr)' : Math.round(rm.fs * 3.6 + 18) + 'px'; }).join(' ');
        return tick + cols.map(function (c) { var w = S.set.widths[c.k] || c.w; return c.k === 'name' ? 'minmax(' + w + 'px, 1fr)' : w + 'px'; }).join(' ');
    }
    // font, row height and icon size for the list and the locations
    function applyFont() {
        var rm = rowMetrics(), f = S.set.font || {}, w = $('fbx');
        w.style.setProperty('--fbx-rowh', rm.row + 'px');
        w.style.setProperty('--fbx-ico', rm.ico + 'px');
        w.style.setProperty('--fbx-cb', rm.cb + 'px');
        w.style.setProperty('--fbx-fs', rm.fs + 'px');
        w.style.setProperty('--fbx-ff', fontCss(f));
        w.style.setProperty('--fbx-fw', /bold/.test(f.style) ? '700' : '400');
        w.style.setProperty('--fbx-fst', /italic/.test(f.style) ? 'italic' : 'normal');
    }
    // row height, icons and the list's font
    function rowMetrics() {
        var f = S.set.font || { size: 13 }, fs = f.size || 13, scale = Math.max(1, fs / 13);
        var base = { compact: [24, 14], normal: [30, 18], large: [40, 24] }[S.set.rows] || [30, 18];
        var ico = Math.round(base[1] * scale), row = Math.max(Math.round(base[0] * scale), fs + 8, ico + 6);
        return { row: row, ico: ico, cb: Math.max(13, Math.min(ico, Math.round(ico * 0.85))), fs: fs };
    }
    function sorted() {
        var f = S.filter.toLowerCase(), re = null;
        if (f.indexOf('*') >= 0 || f.indexOf('?') >= 0) re = new RegExp('^' + f.replace(/[.+^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*').replace(/\?/g, '.') + '$', 'i');
        var v = S.items.filter(function (it) {
            if (!S.set.hidden && it.n.charAt(0) === '.') return false;
            if (!f) return true;
            return re ? re.test(it.n) : it.n.toLowerCase().indexOf(f) >= 0;
        });
        var k = S.sort.k, d = S.sort.d;
        var key = {
            name: function (i) { return i.n.toLowerCase(); }, ext: function (i) { return ext(i).toLowerCase(); }, size: function (i) { return i.s; },
            date: function (i) { return i.m; }, owner: function (i) { return i.o; }, perms: function (i) { return i.p; }, tick: function (i) { return S.ticked[i.n] ? 0 : 1; }
        }[k];
        v.sort(function (a, b) {
            if (S.set.foldersFirst && a.d !== b.d) return a.d ? -1 : 1;
            var x = key(a), y = key(b);
            var c = x < y ? -1 : x > y ? 1 : 0;
            if (!c && k !== 'name') c = a.n.toLowerCase() < b.n.toLowerCase() ? -1 : 1;
            return c * d;
        });
        return v;
    }
    function curName() { var it = S.view[S.cur - (S.path ? 1 : 0)]; return it ? it.n : null; }
    function render(focusName) {
        var cols = shownCols(), rm = rowMetrics(), fit = docked();
        var grid = $('fbx-grid');
        grid.style.setProperty('--fbx-cols', colTemplate(cols, rm, fit));
        grid.classList.toggle('fbx-fit', fit);
        applyFont();
        grid.classList.toggle('fbx-colors', S.set.colors !== false);
        S.view = sorted();
        var cutHere = S.clip && S.clip.op === 'cut' && S.loc && S.clip.loc === S.loc.id && S.clip.path === S.path ? S.clip.names : null;
        if (focusName) {
            for (var i = 0; i < S.view.length; i++) if (S.view[i].n === focusName) { S.cur = i + (S.path ? 1 : 0); break; }
        }
        var total = S.view.length + (S.path ? 1 : 0);
        if (S.cur >= total) S.cur = Math.max(0, total - 1);
        var arrow = function (k) { return S.sort.k === k ? (S.sort.d > 0 ? ' ▲' : ' ▼') : ''; };
        var h = '<div class="fbx-th"><button type="button" data-sort="tick" title="Sort by ticked" aria-label="Sort by ticked">✓' + arrow('tick') + '</button></div>';
        cols.forEach(function (c) {
            h += '<div class="fbx-th"><button type="button" data-sort="' + c.k + '"' + (c.r ? ' class="fbx-r"' : '') + '>' + c.label + arrow(c.k) + '</button><span class="fbx-rs" data-rs="' + c.k + '" aria-hidden="true"></span></div>';
        });
        var n = 0;
        if (S.path) {
            h += '<div class="fbx-row fbx-up' + (S.cur === 0 ? ' fbx-cur' : '') + '" data-i="-1" style="display:contents"><div class="fbx-c"></div><div class="fbx-n">' + UPROW + '<span>..</span></div>';
            cols.slice(1).forEach(function (c) { h += '<div' + (c.k === 'size' ? ' class="fbx-r"' : '') + '>' + (c.k === 'size' ? '&lt;UP&gt;' : '') + '</div>'; });
            h += '</div>';
            n = 1;
        }
        S.view.forEach(function (it, i) {
            var t = !!S.ticked[it.n], k = kindOf(it), cls = 'fbx-row ' + (it.d ? 'fbx-dir' : 'fbx-file') + (t ? ' fbx-tick' : '') + (S.cur === i + n ? ' fbx-cur' : '') + (it.n.charAt(0) === '.' ? ' fbx-dot' : '') + (k ? ' fbx-k-' + k : '') + (cutHere && cutHere.indexOf(it.n) >= 0 ? ' fbx-cutrow' : '');
            h += '<div class="' + cls + '" data-i="' + i + '" style="display:contents">';
            h += '<div class="fbx-c"><input type="checkbox" tabindex="-1" aria-label="Tick ' + esc(it.n) + '"' + (t ? ' checked' : '') + '></div>';
            h += '<div class="fbx-n" title="' + esc(it.n) + (it.l ? ' (link)' : '') + '">' + (it.d ? FOLDER : FILE) + '<span>' + esc(it.n) + '</span>' + (it.l ? svg('link', 12, '#6b7a84') : '') + '</div>';
            cols.slice(1).forEach(function (c) {
                if (c.k === 'ext') h += '<div class="fbx-e">' + esc(ext(it)) + '</div>';
                else if (c.k === 'size') h += '<div class="fbx-r">' + (it.d ? '&lt;DIR&gt;' : fmtSize(it.s)) + '</div>';
                else if (c.k === 'date') h += '<div>' + fmtDate(it.m) + '</div>';
                else if (c.k === 'owner') h += '<div>' + esc(it.o) + '</div>';
                else h += '<div class="fbx-mono">' + esc(it.p) + '</div>';
            });
            h += '</div>';
        });
        if (!S.view.length) h += '<div class="fbx-empty" style="grid-column:1/-1">' + (S.filter ? 'Nothing matches the filter.' : (S.items.length ? 'Only hidden files here - click "Hidden files" to show them.' : 'This folder is empty.')) + '</div>';
        grid.innerHTML = h;
        drawPath();
        drawStatus();
        drawKeys();
        $('fbx-hidden').setAttribute('aria-pressed', S.set.hidden ? 'true' : 'false');
        $('fbx-back').disabled = !S.back.length;
        $('fbx-fwd').disabled = !S.fwd.length;
        $('fbx-up').disabled = !S.path;
        var ro = S.loc && S.loc.access !== 'rw', top = rootTop();
        $('fbx-note').hidden = !ro && !top;
        if (ro) $('fbx-note').textContent = 'Read only: you can open, view, download and copy from "' + S.loc.label + '", but not change it.';
        else if (top) $('fbx-note').textContent = 'The top of the system (/) is protected: here you can view (F3), make a new folder (F7) and see info (F9). Open a folder to work inside it.';
        scrollToCur();
    }
    function drawPath() {
        var h = '<button type="button" data-p="">' + esc(S.loc.label) + '</button>', acc = [];
        if (S.path) S.path.split('/').forEach(function (p) { acc.push(p); h += '<span style="color:#5f6b73">›</span><button type="button" data-p="' + esc(acc.join('/')) + '">' + esc(p) + '</button>'; });
        if (S.list && S.list.real) h += '<span class="fbx-real" title="' + esc(S.list.real) + '">' + esc(S.list.real) + '</span>';
        $('fbx-path').innerHTML = h;
    }
    function tickedNames() { return S.view.filter(function (it) { return S.ticked[it.n]; }).map(function (it) { return it.n; }); }
    function targets() {
        var t = tickedNames();
        if (t.length) return t;
        var c = curName();
        return c ? [c] : [];
    }
    function drawStatus() {
        var t = S.view.filter(function (it) { return S.ticked[it.n]; });
        var bytes = t.reduce(function (a, it) { return a + (it.d ? 0 : it.s); }, 0);
        $('fbx-sel').textContent = t.length + ' of ' + S.view.length + ' ticked' + (bytes ? ' · ' + fmtSize(bytes, false) : '') + (S.list && S.list.truncated ? ' · only the first 20 000 shown' : '') +
            (S.clip ? ' · ' + (S.clip.names.length === 1 ? '"' + S.clip.names[0] + '"' : S.clip.names.length + ' items') + ' to ' + (S.clip.op === 'cut' ? 'move' : 'copy') + ' (Ctrl+V)' : '');
        $('fbx-free').textContent = S.list && S.list.free !== false && S.list.free !== null ? fmtSize(S.list.free, false) + ' free of ' + fmtSize(S.list.total, false) : '';
    }
    function rootTop() { return !!S.loc && S.loc.kind === 'root' && !S.path; }
    // which commands can run now (the key bar, the context menu and the keys use the same rules)
    function cmdState(noItem) {
        var top = rootTop(), ro = !S.loc || S.loc.access !== 'rw', none = noItem || !targets().length, keep = ro || top, it = noItem ? null : itemAt(S.cur);
        var c = S.clip, here = S.loc && S.loc.access === 'rw' && !top;
        return {
            view: !none && !!it, edit: !!it && !it.d && !keep, cut: !none && !keep, copyc: !none && !top,
            paste: !!c && here, copy: !none && !top, move: !none && !keep, mkdir: !ro, delete: !none && !keep,
            rename: !!it && !keep, info: !!it, upload: !keep, download: !none
        };
    }
    function drawKeys() {
        var ok = cmdState();
        var keys = [['F3', 'View', 'view'], ['F4', 'Edit', 'edit'], ['F5', 'Copy', 'copy'], ['F6', 'Move', 'move'], ['F7', 'New folder', 'mkdir'],
            ['F8', 'Delete', 'delete'], ['F2', 'Rename', 'rename'], ['F9', 'Info', 'info'], ['upload', 'Upload', 'upload'], ['download', 'Download', 'download']];
        $('fbx-keys').innerHTML = keys.map(function (k) {
            var lead = k[0].charAt(0) === 'F' ? '<b>' + k[0] + '</b>' : svg(k[0], 16, '#0067a6');
            return '<button type="button" data-cmd="' + k[2] + '"' + (ok[k[2]] ? '' : ' disabled') + '>' + lead + ' ' + k[1] + '</button>';
        }).join('');
    }

    // --- context menu, and cut / copy / paste inside the File Browser ------------------------------------------
    var CTX = [['view', 'View', 'eye', 'F3'], ['edit', 'Edit', 'pencil', 'F4'], '-',
        ['cut', 'Cut', 'cut', 'Ctrl+X'], ['copyc', 'Copy', 'copy', 'Ctrl+C'], ['paste', 'Paste', 'paste', 'Ctrl+V'], '-',
        ['copy', 'Copy to...', 'copyto', 'F5'], ['move', 'Move to...', 'moveto', 'F6'], '-',
        ['delete', 'Delete', 'trash', 'F8'], ['rename', 'Rename', 'rename', 'F2'], '-',
        ['info', 'Properties', 'info', 'F9']];
    function ctxMenu(x, y, noItem) {
        var ok = cmdState(noItem), h = '', sep = false, any = false;
        CTX.forEach(function (c) {
            if (c === '-') { sep = any; return; }
            if (!ok[c[0]]) return;                                     // only what can run now
            if (sep) { h += '<hr>'; sep = false; }
            h += '<button type="button" role="menuitem" data-ctx="' + c[0] + '">' + svg(c[2], 16, '#3d474d') + '<span>' + c[1] + '</span><kbd>' + c[3] + '</kbd></button>';
            any = true;
        });
        var m = $('fbx-ctx');
        if (!any) { m.hidden = true; return; }
        m.innerHTML = h;
        m.hidden = false;
        var r = m.getBoundingClientRect();
        m.style.left = Math.max(4, Math.min(x, window.innerWidth - r.width - 4)) + 'px';
        m.style.top = Math.max(4, Math.min(y, window.innerHeight - r.height - 4)) + 'px';
        m.querySelector('button').focus();
    }
    function ctxClose() { var m = $('fbx-ctx'); if (!m.hidden) { m.hidden = true; $('fbx-panel').focus({ preventScroll: true }); } }
    function clipSet(op) {
        var t = targets();
        if (!t.length) return;
        S.clip = { op: op, loc: S.loc.id, path: S.path, names: t, label: S.loc.label };
        render(curName());
    }
    function paste() {
        var c = S.clip;
        if (!c || !S.loc || S.loc.access !== 'rw' || rootTop()) return;
        var op = c.op === 'cut' ? 'move' : 'copy', dest = { loc: S.loc.id, path: S.path };
        var start = function (policy) {
            api('job_start', { op: op, loc: c.loc, path: c.path, names: c.names, dest_loc: dest.loc, dest_path: dest.path, policy: policy }).then(function (r) {
                if (!r.ok) return alertBox('Paste', r.error);
                if (op === 'move') S.clip = null;
                pollJobs(true);
            });
        };
        api('conflicts', { dest_loc: dest.loc, dest_path: dest.path, names: c.names }).then(function (r) {
            if (!r.ok) return alertBox('Paste', r.error);
            if (!r.conflicts.length) return start('skip');
            var l = r.conflicts.slice(0, 20).map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('');
            choosePolicy('Already there', (r.conflicts.length === 1 ? '"' + esc(r.conflicts[0]) + '" is' : r.conflicts.length + ' items are') + ' already in this folder:<ul>' + l + '</ul>')
                .then(function (p) { if (p) start(p); });
        });
    }
    function scrollToCur() {
        var rows = $('fbx-grid').querySelectorAll('.fbx-row');
        var r = rows[S.cur];
        if (!r) return;
        var cell = r.children[1], box = $('fbx-list'), top = cell.offsetTop, hh = 30;
        if (top - hh < box.scrollTop) box.scrollTop = top - hh;
        else if (top + cell.offsetHeight > box.scrollTop + box.clientHeight) box.scrollTop = top + cell.offsetHeight - box.clientHeight;
    }
    function setCur(i) {
        var total = S.view.length + (S.path ? 1 : 0);
        i = Math.max(0, Math.min(total - 1, i));
        var rows = $('fbx-grid').querySelectorAll('.fbx-row');
        if (rows[S.cur]) rows[S.cur].classList.remove('fbx-cur');
        S.cur = i;
        if (rows[S.cur]) rows[S.cur].classList.add('fbx-cur');
        scrollToCur();
        drawKeys();
    }
    function toggleTick(name) {
        if (S.ticked[name]) delete S.ticked[name]; else S.ticked[name] = 1;
        var i = -1;
        for (var j = 0; j < S.view.length; j++) if (S.view[j].n === name) { i = j; break; }
        var row = $('fbx-grid').querySelectorAll('.fbx-row')[i + (S.path ? 1 : 0)];
        if (row) { row.classList.toggle('fbx-tick', !!S.ticked[name]); row.querySelector('input').checked = !!S.ticked[name]; }
        drawStatus();
        drawKeys();
    }
    function openItem(it, how) {
        if (!it) { goUp(); return; }
        if (it.d) { go(S.loc.id, (S.path ? S.path + '/' : '') + it.n); return; }
        if (how === 'download') { download([it.n]); return; }
        if (how === 'tick') { toggleTick(it.n); return; }
        view(it);
    }
    function itemAt(i) { return S.path ? (i === 0 ? null : S.view[i - 1]) : S.view[i]; }

    // --- dialogs -------------------------------------------------------------------------------------------
    var modalStack = [];
    function modal(o) {
        var m = $('fbx-modal');
        m.innerHTML = '<div class="fbx-dlg' + (o.wide ? ' fbx-wide' : '') + '"><div class="fbx-dh"><h2' + (o.headLeft ? ' style="flex:0 1 auto"' : '') + '>' + esc(o.title) + '</h2>' +
            (o.headLeft ? o.headLeft + '<span style="flex:1"></span>' : '') + (o.headExtra || '') +
            '<button type="button" class="fbx-btn" data-x="1" aria-label="Close" style="border:0;font-size:18px;padding:0 6px">×</button></div><div class="fbx-db">' + (o.body || '') + '</div>' +
            (o.buttons ? '<div class="fbx-df">' + o.buttons.map(function (b, i) { return '<button type="button" class="fbx-btn' + (b.cls ? ' ' + b.cls : '') + '" data-b="' + i + '">' + esc(b.label) + '</button>'; }).join('') + '</div>' : '') + '</div>';
        m.classList.add('fbx-show');
        var close = function (v) {
            m.classList.remove('fbx-show');
            m.innerHTML = '';
            document.removeEventListener('keydown', onKey, true);
            modalStack.pop();
            if (o.onClose) o.onClose(v);
            setTimeout(function () { $('fbx-panel').focus(); }, 0);
        };
        var onKey = function (e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (!o.beforeClose || o.beforeClose()) close(null); }
            else if (e.key === 'Enter' && o.enter !== false && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON') {
                var pri = (o.buttons || []).findIndex(function (b) { return b.cls && b.cls.indexOf('fbx-pri') >= 0 || b.cls === 'fbx-danger'; });
                if (pri >= 0) { e.preventDefault(); m.querySelector('[data-b="' + pri + '"]').click(); }
            } else if (o.onKey) o.onKey(e);
            e.stopPropagation();
        };
        document.addEventListener('keydown', onKey, true);
        modalStack.push(close);
        m.onclick = function (e) {
            var b = e.target.closest('[data-b]'), x = e.target.closest('[data-x]');
            if (x) { if (!o.beforeClose || o.beforeClose()) close(null); return; }
            if (b) { var btn = o.buttons[+b.getAttribute('data-b')]; if (!btn.action || btn.action(m) !== false) close(btn.value === undefined ? btn.label : btn.value); }
            if (o.onClick) o.onClick(e, m);
        };
        var f = m.querySelector('[autofocus]') || m.querySelector('.fbx-pri') || m.querySelector('[data-x]');
        if (f) setTimeout(function () { f.focus(); if (f.select && f.type === 'text') f.select(); }, 0);
        if (o.init) o.init(m);
        return { close: close, el: m };
    }
    function alertBox(title, msg) { return new Promise(function (res) { modal({ title: title, body: '<div style="white-space:pre-wrap">' + esc(msg) + '</div>', buttons: [{ label: 'OK', cls: 'fbx-pri' }], onClose: res }); }); }
    function prompt(title, label, value, okLabel, check) {
        return new Promise(function (res) {
            var val = null;
            modal({
                title: title,
                body: '<label class="fbx-field"><span>' + esc(label) + '</span><input type="text" id="fbx-pv" autofocus value="' + esc(value || '') + '"></label><div class="fbx-err" id="fbx-pe"></div>',
                buttons: [{ label: 'Cancel', value: null }, { label: okLabel || 'OK', cls: 'fbx-pri', action: function (m) {
                    var v = m.querySelector('#fbx-pv').value.trim();
                    var err = check ? check(v) : '';
                    if (err) { m.querySelector('#fbx-pe').textContent = err; return false; }
                    val = v;
                } }],
                init: function (m) {
                    var i = m.querySelector('#fbx-pv'), dot = (value || '').lastIndexOf('.');
                    setTimeout(function () { i.focus(); i.setSelectionRange(0, dot > 0 ? dot : (value || '').length); }, 0);
                },
                onClose: function () { res(val); }
            });
        });
    }
    function nameCheck(v) {
        if (!v) return 'Enter a name.';
        if (v === '.' || v === '..' || v.indexOf('/') >= 0) return 'A name cannot be "." or "..", or contain "/".';
        if (/[\x00-\x1f]/.test(v)) return 'A name cannot contain control characters.';
        return '';
    }
    function choosePolicy(title, msg) {
        return new Promise(function (res) {
            modal({ title: title, body: '<div>' + msg + '</div><div class="fbx-hint">Folders that exist on both sides are merged; this choice is for the files.</div>',
                buttons: [{ label: 'Cancel', value: null }, { label: 'Keep both', value: 'rename' }, { label: 'Skip them', value: 'skip' }, { label: 'Overwrite', value: 'overwrite', cls: 'fbx-pri' }],
                onClose: res });
        });
    }

    // --- commands ------------------------------------------------------------------------------------------
    function cmd(c) {
        var t = targets(), it = itemAt(S.cur);
        if (c === 'view') { if (it && !it.d) view(it); else if (it) openItem(it); }
        else if (rootTop() && c !== 'mkdir' && c !== 'download' && c !== 'info' && c !== 'paste') return;          // the top of the system is protected
        else if (c === 'edit') { if (it && !it.d && S.loc.access === 'rw') edit(it.n); }
        else if (c === 'copy' || c === 'move') { if (t.length && (c === 'copy' || S.loc.access === 'rw')) copyMove(c, t); }
        else if (c === 'mkdir') { if (S.loc.access === 'rw') mkdir(); }
        else if (c === 'delete') { if (t.length && S.loc.access === 'rw') del(t); }
        else if (c === 'rename') { if (it && S.loc.access === 'rw') rename(it.n); }
        else if (c === 'upload') { if (S.loc.access === 'rw') $('fbx-file').click(); }
        else if (c === 'download') { if (t.length) download(t); }
        else if (c === 'info') { if (it) info(it.n); }
        else if (c === 'cut' || c === 'copyc') { if (cmdState()[c]) clipSet(c === 'cut' ? 'cut' : 'copy'); }
        else if (c === 'paste') paste();
    }
    function mkdir() {
        prompt('New folder', 'Name', 'New folder', 'Create', nameCheck).then(function (n) {
            if (!n) return;
            api('mkdir', { loc: S.loc.id, path: S.path, name: n }).then(function (r) {
                if (!r.ok) return alertBox('New folder', r.error);
                go(S.loc.id, S.path, { nohist: true, keepFilter: true, focus: n });
            });
        });
    }
    function rename(name) {
        prompt('Rename', 'New name', name, 'Rename', nameCheck).then(function (n) {
            if (!n || n === name) return;
            api('rename', { loc: S.loc.id, path: S.path, from: name, to: n }).then(function (r) {
                if (!r.ok) return alertBox('Rename', r.error);
                if (S.ticked[name]) { delete S.ticked[name]; S.ticked[n] = 1; }
                go(S.loc.id, S.path, { nohist: true, keepFilter: true, focus: n });
            });
        });
    }
    function del(names) {
        var list = names.slice(0, 30).map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + (names.length > 30 ? '<li>... and ' + (names.length - 30) + ' more</li>' : '');
        modal({ title: 'Delete ' + (names.length === 1 ? '"' + names[0] + '"' : names.length + ' items'),
            body: '<div>These are deleted for good, folders with everything in them:</div><ul>' + list + '</ul>',
            buttons: [{ label: 'Cancel', value: null }, { label: 'Delete', cls: 'fbx-danger', value: 1 }],
            onClose: function (v) { if (v) startJob({ op: 'delete', loc: S.loc.id, path: S.path, names: names }); } });
    }
    function startJob(p) {
        return api('job_start', p).then(function (r) {
            if (!r.ok) return alertBox('Not started', r.error);
            S.ticked = {};
            pollJobs(true);
        });
    }
    function copyMove(op, names) {
        var dest = { loc: S.loc.access === 'rw' && !rootTop() ? S.loc.id : null, path: S.path };
        var writable = S.locs.filter(function (l) { return l.access === 'rw'; });
        if (!writable.length) return alertBox(op === 'copy' ? 'Copy' : 'Move', 'You cannot write anywhere on this NAS.');
        if (!dest.loc) { var w0 = writable.filter(function (l) { return l.kind !== 'root'; })[0] || writable[0]; dest = { loc: w0.id, path: '' }; }
        var open = {}, pol = 'ask';
        function treeHtml(m) {
            var h = '';
            var add = function (locId, path, label, depth) {
                var key = locId + '|' + path, on = dest.loc === locId && dest.path === path;
                var kids = open[key];
                h += '<button type="button" data-l="' + esc(locId) + '" data-p="' + esc(path) + '" class="' + (on ? 'fbx-on' : '') + '" style="padding-left:' + (8 + depth * 18) + 'px">' +
                    (kids ? '▾ ' : '▸ ') + esc(label) + '</button>';
                if (kids) kids.forEach(function (d) { add(locId, path ? path + '/' + d : d, d, depth + 1); });
            };
            writable.forEach(function (l) { add(l.id, '', l.label, 0); });
            m.querySelector('#fbx-tree').innerHTML = h;
            var lbl = locById(dest.loc).label + (dest.path ? ' › ' + dest.path.split('/').join(' › ') : '');
            m.querySelector('#fbx-dest').textContent = lbl;
            var on = m.querySelector('#fbx-tree .fbx-on');
            if (on) on.scrollIntoView({ block: 'nearest' });
        }
        function expand(m, locId, path, force) {
            var key = locId + '|' + path;
            if (open[key] && !force) { delete open[key]; treeHtml(m); return Promise.resolve(); }
            return api('tree', { loc: locId, path: path }).then(function (r) { open[key] = r.ok ? r.tree.dirs : []; treeHtml(m); });
        }
        var word = op === 'copy' ? 'Copy' : 'Move';
        modal({
            title: word + ' ' + (names.length === 1 ? '"' + names[0] + '"' : names.length + ' items'),
            body: '<div class="fbx-field"><span>From</span><div>' + esc(S.loc.label + (S.path ? ' › ' + S.path.split('/').join(' › ') : '')) + '</div>' +
                '<span>To</span><div id="fbx-dest" style="font-weight:600"></div></div>' +
                '<div class="fbx-hint">Choose a folder (only places you can write to). Click a folder to choose it, click again to open or close it.</div>' +
                '<div class="fbx-tree" id="fbx-tree"></div>' +
                '<label class="fbx-field"><span>If a file exists</span><select id="fbx-pol"><option value="ask">Ask me</option><option value="overwrite">Overwrite</option><option value="skip">Skip</option><option value="rename">Keep both (rename)</option></select></label>' +
                '<div class="fbx-hint">The NAS does the ' + (op === 'copy' ? 'copying' : 'moving') + ', so it carries on if you close this page. Progress shows in the status bar.</div>',
            buttons: [{ label: 'Cancel', value: null }, { label: word, cls: 'fbx-pri', value: 'go', action: function (m) { pol = m.querySelector('#fbx-pol').value; } }],
            init: function (m) {
                m.querySelector('#fbx-pol').value = S.lastPol || 'ask';
                var chain = Promise.resolve(), acc = '';
                chain = chain.then(function () { return expand(m, dest.loc, '', true); });
                (dest.path ? dest.path.split('/') : []).forEach(function (p) {
                    acc = acc ? acc + '/' + p : p;
                    var here = acc;
                    chain = chain.then(function () { return expand(m, dest.loc, here, true); });
                });
                chain.then(function () { treeHtml(m); });
                treeHtml(m);
            },
            onClick: function (e, m) {
                var b = e.target.closest('#fbx-tree button');
                if (!b) return;
                var l = b.getAttribute('data-l'), p = b.getAttribute('data-p');
                if (locById(l).kind === 'root' && p === '') { expand(m, l, p); return; }          // "/" itself is protected
                if (dest.loc === l && dest.path === p) expand(m, l, p);
                else { dest = { loc: l, path: p }; treeHtml(m); if (!open[l + '|' + p]) expand(m, l, p, true); }
            },
            onClose: function (v) {
                if (v !== 'go') return;
                S.lastPol = pol;
                var start = function (policy) { startJob({ op: op, loc: S.loc.id, path: S.path, names: names, dest_loc: dest.loc, dest_path: dest.path, policy: policy }); };
                if (pol !== 'ask') return start(pol);
                api('conflicts', { dest_loc: dest.loc, dest_path: dest.path, names: names }).then(function (r) {
                    if (!r.ok) return alertBox(word, r.error);
                    if (!r.conflicts.length) return start('skip');
                    var l = r.conflicts.slice(0, 20).map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('');
                    choosePolicy('Already there', (r.conflicts.length === 1 ? '"' + esc(r.conflicts[0]) + '" is' : r.conflicts.length + ' items are') + ' already in the destination:<ul>' + l + '</ul>')
                        .then(function (p) { if (p) start(p); });
                });
            }
        });
    }
    function download(names) {
        var a = document.createElement('a');
        a.href = dlUrl(names, false);
        a.download = '';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    // --- view and edit -------------------------------------------------------------------------------------
    function view(it) {
        var n = it.n, url = dlUrl([n], true), body;
        var kind = IMG.test(n) ? 'img' : VID.test(n) ? 'video' : AUD.test(n) ? 'audio' : PDF.test(n) ? 'pdf' : 'text';
        var media = S.view.filter(function (x) { return !x.d && (IMG.test(x.n) || VID.test(x.n) || AUD.test(x.n)); });
        var idx = media.indexOf(it);
        var nav = (kind !== 'text' && kind !== 'pdf' && media.length > 1) ?
            '<button type="button" class="fbx-btn" data-nav="-1" aria-label="Previous (Left)">‹</button><button type="button" class="fbx-btn" data-nav="1" aria-label="Next (Right)">›</button>' : '';
        if (kind === 'img') body = '<div class="fbx-view"><img src="' + esc(url) + '" alt="' + esc(n) + '"></div>';
        else if (kind === 'video') body = '<div class="fbx-view"><video src="' + esc(url) + '" controls autoplay></video></div>';
        else if (kind === 'audio') body = '<div class="fbx-view"><audio src="' + esc(url) + '" controls autoplay></audio></div>';
        else if (kind === 'pdf') body = '<div class="fbx-view"><iframe src="' + esc(url) + '" title="' + esc(n) + '"></iframe></div>';
        else body = '<div class="fbx-view" id="fbx-vt"><div class="fbx-hint">Loading...</div></div>';
        var d = modal({ title: n, wide: true, body: body, headLeft: kind === 'text' ? '<span class="fbx-switch" id="fbx-vmodes" role="group" aria-label="Show as"></span>' : '', headExtra: nav + '<a class="fbx-btn" style="display:inline-flex;align-items:center;text-decoration:none" href="' + esc(dlUrl([n], false)) + '" download>' + svg('download', 14) + '&nbsp;Download</a>',
            onKey: function (e) {
                if (idx >= 0 && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) { e.preventDefault(); step(e.key === 'ArrowRight' ? 1 : -1); }
                if (e.key === 'F3') { e.preventDefault(); d.close(); }
            },
            onClick: function (e) { var b = e.target.closest('[data-nav]'); if (b) step(+b.getAttribute('data-nav')); } });
        function step(k) {
            if (idx < 0) return;
            var nx = media[(idx + k + media.length) % media.length];
            d.close();
            for (var i = 0; i < S.view.length; i++) if (S.view[i] === nx) setCur(i + (S.path ? 1 : 0));
            view(nx);
        }
        if (kind === 'text') textView(n);
    }
    // a file that is not a picture, video, sound or PDF: as text, as hex, or "text only" (the readable runs, like strings)
    function textView(n) {
        var loc = S.loc.id, path = S.path, PAGE = 65536;
        var st = { bytes: [], size: 0, binary: false, text: null, textErr: '', mode: '' };
        function box() { return document.getElementById('fbx-vt'); }
        function setModes() {
            var sw = document.getElementById('fbx-vmodes');
            if (!sw) return;
            sw.innerHTML = (st.binary ? [] : [['text', 'Text']]).concat([['hex', 'Hex'], ['strings', 'Text only']]).map(function (x) {
                return '<button type="button" data-vm="' + x[0] + '" aria-pressed="' + (st.mode === x[0]) + '">' + x[1] + '</button>';
            }).join('');
        }
        function loaded() { return st.bytes.reduce(function (a, b) { return a + b.length; }, 0); }
        function more() {
            var have = loaded();
            return have < st.size ? '<div style="padding:8px;text-align:center"><button type="button" class="fbx-btn" data-more="1">Show more (' + fmtSize(have, false) + ' of ' + fmtSize(st.size, false) + ' shown)</button></div>' : '';
        }
        function hexText() {
            var out = [], off = 0, h = '0123456789abcdef';
            st.bytes.forEach(function (chunk) {
                for (var i = 0; i < chunk.length; i += 16) {
                    var line = ('0000000' + (off + i).toString(16)).slice(-8) + '  ', asc = '';
                    for (var j = 0; j < 16; j++) {
                        if (i + j < chunk.length) { var c = chunk[i + j]; line += h[c >> 4] + h[c & 15] + ' '; asc += c >= 32 && c < 127 ? String.fromCharCode(c) : '.'; }
                        else line += '   ';
                        if (j === 7) line += ' ';
                    }
                    out.push(line + ' |' + asc + '|');
                }
                off += chunk.length;
            });
            return out.join('\n');
        }
        function stringsText() {
            // runs of 4 or more readable characters (ASCII, tabs), one per line
            var out = [], cur = '';
            st.bytes.forEach(function (chunk) {
                for (var i = 0; i < chunk.length; i++) {
                    var c = chunk[i];
                    if ((c >= 32 && c < 127) || c === 9) cur += String.fromCharCode(c);
                    else { if (cur.length >= 4) out.push(cur); cur = ''; }
                }
            });
            if (cur.length >= 4) out.push(cur);
            return out.length ? out.join('\n') : '(no readable text)';
        }
        function show() {
            var b = box();
            if (!b) return;
            setModes();
            if (st.mode === 'text') {
                if (st.text === null) { b.innerHTML = '<div style="text-align:center"><div>' + esc(st.textErr) + '</div><div class="fbx-hint" style="margin-top:8px">Try Hex or Text only, or Download it.</div></div>'; return; }
                b.innerHTML = '<pre></pre>';
                b.firstChild.textContent = st.text;
                return;
            }
            b.innerHTML = '<div style="flex:1;align-self:stretch;overflow:auto;background:#fff"><pre style="overflow:visible"></pre>' + more() + '</div>';
            var pre = b.querySelector('pre');
            pre.style.whiteSpace = st.mode === 'hex' ? 'pre' : 'pre-wrap';
            pre.textContent = st.mode === 'hex' ? hexText() : stringsText();
        }
        function load() {
            return api('read_bytes', { loc: loc, path: path, name: n, offset: loaded(), length: PAGE }).then(function (r) {
                if (!r.ok) { var b = box(); if (b) b.innerHTML = '<div>' + esc(r.error) + '</div>'; return false; }
                var bin = atob(r.bytes.data), a = new Uint8Array(bin.length);
                for (var i = 0; i < bin.length; i++) a[i] = bin.charCodeAt(i);
                if (!st.bytes.length) st.binary = r.bytes.binary;
                st.bytes.push(a);
                st.size = r.bytes.size;
                return true;
            });
        }
        var b0 = box();
        b0.addEventListener('click', function (e) {
            if (e.target.closest('[data-more]')) { load().then(show); }
        });
        document.getElementById('fbx-vmodes').addEventListener('click', function (e) {
            var x = e.target.closest('[data-vm]');
            if (x) { st.mode = x.getAttribute('data-vm'); show(); }
        });
        load().then(function (ok) {
            if (!ok) return;
            if (st.binary) { st.mode = 'hex'; show(); return; }
            api('read_text', { loc: loc, path: path, name: n, mode: 'view' }).then(function (r) {
                if (r.ok) st.text = r.file.text; else st.textErr = r.error;
                st.mode = r.ok ? 'text' : 'hex';
                if (!r.ok && /not a text/.test(r.error)) st.binary = true;
                show();
            });
        });
    }
    function edit(name, isNew) {
        var load = isNew ? Promise.resolve({ ok: true, file: { text: '', mtime: null } }) : api('read_text', { loc: S.loc.id, path: S.path, name: name, mode: 'edit' });
        load.then(function (r) {
            if (!r.ok) return alertBox('Edit "' + name + '"', r.error);
            var orig = r.file.text, mtime = r.file.mtime;
            var save = function (m, thenClose) {
                var ta = m.querySelector('textarea');
                return api('save_text', { loc: S.loc.id, path: S.path, name: name, text: ta.value, mtime: mtime }).then(function (s) {
                    if (!s.ok) { m.querySelector('#fbx-es').textContent = s.error; m.querySelector('#fbx-es').className = 'fbx-err'; return false; }
                    orig = ta.value; mtime = s.mtime;
                    m.querySelector('#fbx-es').textContent = 'Saved.';
                    m.querySelector('#fbx-es').className = 'fbx-hint';
                    refresh();
                    if (thenClose) dlg.close(1);
                    return true;
                });
            };
            var dlg = modal({ title: 'Edit: ' + name, wide: true, enter: false,
                body: '<textarea class="fbx-edit" spellcheck="false" autofocus></textarea><div class="fbx-hint" id="fbx-es">Ctrl+S saves. Esc closes.</div>',
                buttons: [{ label: 'Close', value: null }, { label: 'Save', cls: 'fbx-pri', action: function (m) { save(m, false); return false; } }],
                init: function (m) { var ta = m.querySelector('textarea'); ta.value = orig; ta.addEventListener('keydown', function (e) {
                    if (e.key === 'Tab' && !e.shiftKey) { e.preventDefault(); var s = ta.selectionStart; ta.setRangeText('\t', s, ta.selectionEnd, 'end'); }
                }); },
                onKey: function (e) { if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); save(dlg.el, false); } },
                beforeClose: function () {
                    var ta = dlg.el.querySelector('textarea');
                    return !ta || ta.value === orig || window.confirm('Close without saving your changes?');
                } });
        });
    }

    // --- uploads ------------------------------------------------------------------------------------------
    // Files go in pieces (4 MB, smaller if the web server asks for it), each one a normal form upload that the
    // NAS appends to a hidden part file on the disk - so neither PHP's limits nor the NAS's memory matter.
    function askOwners(list) {
        // administrators: each file's name in the destination (editable) and who it belongs to;
        // "Remember for all" keeps that owner (and the names) for the rest of the files
        var out = [], i = 0, all = null;
        if (!S.me.admin || !S.me.owners || !S.me.owners.length) return Promise.resolve(list.map(function (f) { return { name: f.name, owner: '' }; }));
        return new Promise(function (res) {
            var next = function () {
                if (i >= list.length) return res(out);
                if (all !== null) { out.push({ name: list[i].name, owner: all }); i++; return next(); }
                var def = S.lastOwner && S.me.owners.indexOf(S.lastOwner) >= 0 ? S.lastOwner : S.me.user;
                var rest = list.length - i, chosen = null;
                modal({ title: 'Upload' + (list.length > 1 ? ' (' + (i + 1) + ' of ' + list.length + ')' : ''),
                    body: '<label class="fbx-field"><span>Save as</span><input type="text" id="fbx-up-name" value="' + esc(list[i].name) + '" spellcheck="false" autofocus></label>' +
                        '<label class="fbx-field"><span>Owner</span><select id="fbx-own" style="justify-self:start;min-width:140px">' +
                        S.me.owners.map(function (u) { return '<option' + (u === def ? ' selected' : '') + '>' + esc(u) + '</option>'; }).join('') + '</select></label>' +
                        (rest > 1 ? '<label><input type="checkbox" id="fbx-own-all" checked> Remember for all ' + rest + ' files (they keep their names)</label>' : '') +
                        '<div class="fbx-hint">The new file belongs to the owner and their main group.</div><div class="fbx-err" id="fbx-up-err"></div>',
                    buttons: [{ label: 'Cancel', value: null }, { label: 'Upload', cls: 'fbx-pri', value: 'go', action: function (m) {
                        var n = m.querySelector('#fbx-up-name').value.trim(), err = nameCheck(n);
                        if (err) { m.querySelector('#fbx-up-err').textContent = err; return false; }
                        chosen = { name: n, u: m.querySelector('#fbx-own').value, all: !!(m.querySelector('#fbx-own-all') || {}).checked };
                    } }],
                    init: function (m) {
                        var inp = m.querySelector('#fbx-up-name'), dot = list[i].name.lastIndexOf('.');
                        setTimeout(function () { inp.focus(); inp.setSelectionRange(0, dot > 0 ? dot : inp.value.length); }, 0);
                    },
                    onClose: function (v) {
                        if (v !== 'go' || !chosen) return res(null);
                        S.lastOwner = chosen.u;
                        out.push({ name: chosen.name, owner: chosen.u });
                        if (chosen.all) all = chosen.u;
                        i++;
                        setTimeout(next, 0);
                    } });
            };
            next();
        });
    }
    function upload(files) {
        if (!files.length || !S.loc || S.loc.access !== 'rw') return;
        if (rootTop()) return alertBox('Upload', 'The top of the system (/) is protected. Open a folder first.');
        if (S.uploads) return alertBox('Upload', 'An upload is still running. Wait for it to finish.');
        var loc = S.loc.id, path = S.path, list = Array.prototype.slice.call(files);
        askOwners(list).then(function (to) {
            if (!to) return;
            api('conflicts', { dest_loc: loc, dest_path: path, names: to.map(function (t) { return t.name; }) }).then(function (r) {
                if (!r.ok) return alertBox('Upload', r.error);
                var go2 = function (policy) {
                    if (!policy) return;
                    var total = list.reduce(function (a, f) { return a + f.size; }, 0);
                    S.uploads = { list: list, to: to, i: 0, base: 0, cur: 0, total: total, stop: false, policy: policy, errors: [], loc: loc, path: path };
                    nextUpload();
                };
                if (!r.conflicts.length) return go2('overwrite');
                choosePolicy('Upload', (r.conflicts.length === 1 ? '"' + esc(r.conflicts[0]) + '" is' : r.conflicts.length + ' files are') + ' already in this folder.').then(go2);
            });
        });
    }
    function nextUpload() {
        var U = S.uploads;
        if (!U) return;
        if (U.stop || U.i >= U.list.length) {
            S.uploads = null;
            drawJob();
            if (S.loc && S.loc.id === U.loc && S.path === U.path) refresh();
            if (U.errors.length) alertBox('Upload', U.errors.join('\n'));
            return;
        }
        var f = U.list[U.i];
        U.cur = 0;
        drawJob();
        var t = U.to[U.i];
        api('upload_start', { loc: U.loc, path: U.path, name: t.name, size: f.size, policy: U.policy, owner: t.owner }).then(function (r) {
            if (!r.ok) { U.errors.push(t.name + ': ' + r.error); U.base += f.size; U.i++; return nextUpload(); }
            if (r.upload.skipped) { U.base += f.size; U.i++; return nextUpload(); }
            U.id = r.upload.id;
            sendChunk(f, 0, 0);
        });
    }
    // what the web server answered, when it is not the app's JSON (an error page, a PHP message)
    function serverText(status, text) {
        var t = String(text || '').replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
        return 'the NAS answered HTTP ' + status + (t ? ': "' + (t.length > 240 ? t.slice(0, 240) + '...' : t) + '"' : ' with an empty page');
    }
    function sendChunk(f, off, tries) {
        var U = S.uploads;
        if (!U) return;
        if (U.stop) { api('upload_abort', { id: U.id }); U.i = U.list.length; return nextUpload(); }
        if (off >= f.size) {
            return api('upload_finish', { id: U.id }).then(function (r) {
                if (!r.ok) U.errors.push(f.name + ': ' + r.error);
                U.i++; U.base += f.size; nextUpload();
            });
        }
        var end = Math.min(f.size, off + S.chunk), fd = new FormData();
        fd.append('chunk', f.slice(off, end), 'piece');
        var status = 0;
        fetch(BASE + 'api.php?action=upload_chunk&id=' + U.id + '&offset=' + off + (S.as ? '&as=' + encodeURIComponent(S.as) : ''),
            { method: 'POST', credentials: 'same-origin', headers: { 'X-FileBrowser': '1' }, body: fd })
            .then(function (r) { status = r.status; return r.text(); })
            .then(function (txt) {
                var r = null;
                try { r = JSON.parse(txt); } catch (e) {}
                if (!r) {
                    if (status === 413 && S.chunk > 262144) { S.chunk = Math.max(262144, Math.floor(S.chunk / 4)); return sendChunk(f, off, tries); }
                    throw new Error(serverText(status, txt));
                }
                if (r.ok) { U.cur = r.have; drawJob(); touch(); return sendChunk(f, r.have, 0); }
                if (r.resync) return sendChunk(f, r.have, tries + 1);
                if (r.smaller && S.chunk > 65536) { S.chunk = Math.max(65536, Math.floor(S.chunk / 4)); return sendChunk(f, off, tries); }
                throw new Error(r.error);
            })
            .catch(function (e) {
                var msg = e && e.message ? e.message : 'the upload stopped';
                if (tries < 3) return setTimeout(function () { sendChunk(f, off, tries + 1); }, 1500);
                U.errors.push(f.name + ': ' + (/^the NAS answered|^NetworkError|^Failed to fetch/.test(msg) ? msg.replace(/^NetworkError.*|^Failed to fetch.*/, 'the connection to the NAS was lost') : msg));
                api('upload_abort', { id: U.id });
                U.base += f.size; U.i++; nextUpload();
            });
    }

    // --- background jobs: status bar ------------------------------------------------------------------------
    var pollT = 0;
    function pollJobs(soon) {
        clearTimeout(pollT);
        api('jobs').then(function (r) {
            if (!r.ok) return;
            var was = S.jobs.filter(function (j) { return j.state === 'running' || j.state === 'queued'; }).map(function (j) { return j.id; });
            S.jobs = r.jobs;
            var running = S.jobs.filter(function (j) { return j.state === 'running' || j.state === 'queued'; });
            S.jobs.forEach(function (j) {
                if (was.indexOf(j.id) >= 0 && running.indexOf(j) < 0) {
                    refresh();
                    if (j.state === 'failed') alertBox(j.label + ': finished with problems', j.errors.join('\n'));
                }
            });
            drawJob();
            if (running.length) pollT = setTimeout(pollJobs, 1000);
        });
        if (soon) refresh();
    }
    function drawJob() {
        var el = $('fbx-job'), U = S.uploads;
        if (U) {
            var f = U.list[U.i], done = (U.base || 0) + (U.cur || 0), pct = U.total ? Math.floor(done * 100 / U.total) : 100;
            el.innerHTML = '<span class="fbx-bar"><i style="width:' + pct + '%"></i></span><span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">Uploading ' +
                (U.i + 1) + ' of ' + U.list.length + ': ' + esc(f ? f.name : '') + ' · ' + pct + '%</span><button type="button" class="fbx-linkbtn" data-stop="up">Stop</button>';
            return;
        }
        var j = S.jobs.filter(function (x) { return x.state === 'running' || x.state === 'queued'; })[0];
        if (!j) { el.innerHTML = ''; return; }
        var pct2 = j.op === 'delete' ? (j.files ? Math.floor(j.filesDone * 100 / j.files) : 0) : (j.bytes ? Math.floor(j.bytesDone * 100 / j.bytes) : (j.files ? Math.floor(j.filesDone * 100 / j.files) : 0));
        el.innerHTML = '<span class="fbx-bar"><i style="width:' + pct2 + '%"></i></span><span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(j.label) + ': ' + pct2 + '%' +
            (j.op !== 'delete' && j.bytes ? ' (' + fmtSize(j.bytesDone, false) + ' of ' + fmtSize(j.bytes, false) + ')' : '') + (j.current ? ' · ' + esc(j.current) : '') + '</span>' +
            '<button type="button" class="fbx-linkbtn" data-stop="' + esc(j.id) + '">Stop</button>';
    }

    // --- settings dialog -------------------------------------------------------------------------------------
    var FONTS = ['Arial', 'Bahnschrift', 'Calibri', 'Cambria', 'Candara', 'Cascadia Code', 'Cascadia Mono', 'Comic Sans MS', 'Consolas',
        'Constantia', 'Corbel', 'Courier New', 'DejaVu Sans', 'DejaVu Sans Mono', 'Fira Code', 'Fira Sans', 'Franklin Gothic Medium', 'Georgia',
        'Helvetica', 'Inter', 'JetBrains Mono', 'Liberation Mono', 'Liberation Sans', 'Lucida Console', 'Lucida Sans Unicode', 'Menlo', 'Monaco',
        'Noto Sans', 'Noto Sans Mono', 'Open Sans', 'Palatino Linotype', 'Roboto', 'Roboto Mono', 'Segoe UI', 'Source Code Pro', 'Tahoma',
        'Times New Roman', 'Trebuchet MS', 'Ubuntu', 'Ubuntu Mono', 'Verdana'];
    // the fonts of that list this computer has (a font that is missing measures the same as the fallback)
    function installedFonts() {
        if (S.fonts) return S.fonts;
        var c = document.createElement('canvas').getContext('2d'), t = 'mmmmmmmmmmlli10OQ@#WwIi', bases = ['monospace', 'serif', 'sans-serif'], w = {};
        bases.forEach(function (b) { c.font = '72px ' + b; w[b] = c.measureText(t).width; });
        S.fonts = FONTS.filter(function (f) { return bases.some(function (b) { c.font = '72px "' + f + '", ' + b; return c.measureText(t).width !== w[b]; }); });
        return S.fonts;
    }
    function settingsDlg() {
        var s = S.set, f = s.font || { family: '', style: 'regular', size: 13 }, colors = s.colors !== false;
        var colBox = COLS.slice(1).map(function (c) { return '<label><input type="checkbox" data-col="' + c.k + '"' + (s.columns[c.k] ? ' checked' : '') + '> ' + c.label + '</label>'; }).join('');
        var opt = function (v, cur, label) { return '<option value="' + esc(v) + '"' + (v === cur ? ' selected' : '') + '>' + esc(label) + '</option>'; };
        var fams = installedFonts().slice();
        if (f.family && fams.indexOf(f.family) < 0) fams.push(f.family);
        var famOpts = function (list) { return opt('', f.family, 'Default (as the dashboard)') + list.map(function (n) { return opt(n, f.family, n); }).join(''); };
        var sizes = [9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 20, 22, 24];
        var legend = '<span style="color:#0b6b1d">program</span><span style="color:#3a9446">script</span><span style="color:#1f5bd0">picture, video, sound</span><span style="color:#7b3aa8">document</span><span>other</span>';
        var d = modal({ title: 'Panel settings',
            body: '<div class="fbx-hint">Saved for ' + esc(S.me.real) + ' only.</div>' +
                '<div><div class="fbx-sec">Columns</div><div class="fbx-cols" style="margin-top:6px"><label><input type="checkbox" checked disabled> Name</label>' + colBox + '</div>' +
                (docked() ? '<div class="fbx-hint" style="margin-top:6px">In the dashboard pane only Name and Ext are shown, as it is narrow. The other columns show in Floating and Full screen.</div>' : '') +
                '<div class="fbx-hint" style="margin-top:6px">Drag the edge of a column header to change its width. <button type="button" class="fbx-btn fbx-left" id="fbx-rw" style="height:auto">Reset widths</button></div></div>' +
                '<label><input type="checkbox" id="fbx-s-hidden"' + (s.hidden ? ' checked' : '') + '> Show hidden files (names starting with a dot' + (S.me.admin ? '; and Root, the whole system' : '') + ')</label>' +
                '<label><input type="checkbox" id="fbx-s-ff"' + (s.foldersFirst ? ' checked' : '') + '> Folders first</label>' +
                '<div class="fbx-field">' +
                '<span>Sizes</span><select id="fbx-s-sizes">' + opt('short', s.sizes, 'Short (5.8 GB)') + opt('exact', s.sizes, 'Exact (6 203 355 136)') + '</select>' +
                '<span>Dates</span><select id="fbx-s-dates">' + opt('iso', s.dates, '2026-12-03 14:10') + opt('dmy', s.dates, '03/12/2026 14:10') + opt('mdy', s.dates, '12/03/2026 14:10') + opt('long', s.dates, '3 Dec 2026, 14:10') + '</select>' +
                '<span>Row height</span><select id="fbx-s-rows">' + opt('compact', s.rows, 'Compact') + opt('normal', s.rows, 'Normal') + opt('large', s.rows, 'Large') + '</select>' +
                '</div>' +
                '<div class="fbx-sec">Font of the list</div>' +
                '<div class="fbx-field">' +
                '<span>Family</span><div style="display:flex;gap:6px"><select id="fbx-s-ff2" style="flex:1">' + famOpts(fams) + '</select>' +
                    (window.queryLocalFonts && window.isSecureContext ? '<button type="button" class="fbx-btn" id="fbx-s-allf" title="Asks the browser for every font on this computer">All fonts...</button>' : '') + '</div>' +
                '<span>Style</span><select id="fbx-s-fst">' + opt('regular', f.style, 'Regular') + opt('bold', f.style, 'Bold') + opt('italic', f.style, 'Italic') + opt('bolditalic', f.style, 'Bold italic') + '</select>' +
                '<span>Size</span><select id="fbx-s-fsz">' + sizes.map(function (n) { return '<option value="' + n + '"' + (n === f.size ? ' selected' : '') + '>' + n + '</option>'; }).join('') + '</select>' +
                '</div>' +
                '<div class="fbx-preview" id="fbx-s-pv">' + FOLDER + ' Holiday 2026 &nbsp; ' + FILE + ' readme.txt &nbsp; 0123456789 &nbsp; ilI1 O0</div>' +
                '<div class="fbx-sec">File type colours</div>' +
                '<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap"><span class="fbx-switch" id="fbx-s-col"><button type="button" data-v="1" aria-pressed="' + colors + '">ON</button><button type="button" data-v="0" aria-pressed="' + !colors + '">OFF</button></span>' +
                '<span class="fbx-legend">' + legend + '</span></div>' +
                '<div class="fbx-hint">Programs: files with the x (execute) attribute and no extension or a program extension (.bin, .run, .AppImage...), and Windows programs (.exe, .msi). ' +
                'Shares give every file the x attribute, so x alone does not count there. Scripts (.sh, .py, .ps1, .bat...) are green whatever their attribute.</div>' +
                '<div class="fbx-field">' +
                '<span>Start in</span><select id="fbx-s-start">' + opt('last', s.start, 'The last folder I used') + S.locs.map(function (l) { return opt(l.id, s.start, l.label); }).join('') + '</select>' +
                '<span>Double-click a file</span><select id="fbx-s-dbl">' + opt('view', s.dblclick, 'View it (F3)') + opt('download', s.dblclick, 'Download it') + opt('tick', s.dblclick, 'Tick it') + '</select>' +
                '</div>' +
                '<div class="fbx-hint">Keys: arrows move · Space or Insert ticks · Ctrl+A ticks all · Enter opens · Backspace goes up · Alt+Left/Right back and forward · F9 file info · Delete deletes. ' +
                'Hold Shift to show files as links; Shift+click opens one in a new browser tab.</div>',
            buttons: [{ label: 'Reset to defaults', cls: 'fbx-left', action: function () { resetSettings(); return true; } }, { label: 'Cancel', value: null }, { label: 'Save', cls: 'fbx-pri', action: function (m) {
                m.querySelectorAll('[data-col]').forEach(function (c) { s.columns[c.getAttribute('data-col')] = c.checked; });
                s.hidden = m.querySelector('#fbx-s-hidden').checked;
                s.foldersFirst = m.querySelector('#fbx-s-ff').checked;
                s.sizes = m.querySelector('#fbx-s-sizes').value;
                s.dates = m.querySelector('#fbx-s-dates').value;
                s.rows = m.querySelector('#fbx-s-rows').value;
                s.font = font(m);
                s.colors = colors;
                s.start = m.querySelector('#fbx-s-start').value;
                s.dblclick = m.querySelector('#fbx-s-dbl').value;
                saveSettings(true);
                drawLocs();
                render(curName());
            } }],
            init: function (m) { preview(m); },
            onClick: function (e, m) {
                if (e.target.id === 'fbx-rw') { s.widths = {}; saveSettings(true); render(curName()); e.target.textContent = 'Widths reset'; }
                var c = e.target.closest('#fbx-s-col [data-v]');
                if (c) { colors = c.getAttribute('data-v') === '1'; m.querySelectorAll('#fbx-s-col button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === c)); }); }
                if (e.target.id === 'fbx-s-allf') {
                    window.queryLocalFonts().then(function (list) {
                        var seen = {}, names = [];
                        list.forEach(function (x) { if (!seen[x.family]) { seen[x.family] = 1; names.push(x.family); } });
                        names = names.filter(function (n) { return /^[A-Za-z0-9 ._-]{1,60}$/.test(n); }).sort();
                        var sel = m.querySelector('#fbx-s-ff2'), cur = sel.value;
                        sel.innerHTML = famOpts(names);
                        sel.value = cur;
                    }, function () {});
                }
            } });
        function font(m) { return { family: m.querySelector('#fbx-s-ff2').value, style: m.querySelector('#fbx-s-fst').value, size: +m.querySelector('#fbx-s-fsz').value }; }
        function preview(m) {
            var x = font(m), pv = m.querySelector('#fbx-s-pv');
            pv.style.fontFamily = fontCss(x);
            pv.style.fontSize = x.size + 'px';
            pv.style.fontWeight = /bold/.test(x.style) ? '700' : '400';
            pv.style.fontStyle = /italic/.test(x.style) ? 'italic' : 'normal';
        }
        ['#fbx-s-ff2', '#fbx-s-fst', '#fbx-s-fsz'].forEach(function (q) { d.el.querySelector(q).addEventListener('change', function () { preview(d.el); }); });
    }
    function resetSettings() {
        api('settings', { settings: { window: S.set.window, float: S.set.float, last: S.set.last } }).then(function (r) { if (r.ok) { S.set = r.settings; drawLocs(); render(curName()); } });
    }

    // --- file info (F9) -------------------------------------------------------------------------------------
    function fmtDateS(t) { return fmtDate(t) + ':' + p2(new Date(t * 1000).getSeconds()); }
    function info(name) {
        api('info', { loc: S.loc.id, path: S.path, name: name }).then(function (r) {
            if (!r.ok) return alertBox('Info', r.error);
            showInfo(r.info);
        });
    }
    function showInfo(i) {
        var can = i.canChange, link = i.kind === 'link', canMode = can && !link;
        var oct = function (m) { return ('0000' + m.toString(8)).slice(-4); };
        var who = ['Owner', 'Group', 'Others'], bits = [[256, 128, 64], [32, 16, 8], [4, 2, 1]];
        var table = '<table class="fbx-rwx"><tr><th></th><th>Read</th><th>Write</th><th>Execute</th></tr>' + who.map(function (w, r) {
            return '<tr><td>' + w + '</td>' + bits[r].map(function (b) { return '<td><input type="checkbox" data-bit="' + b + '"' + (i.mode & b ? ' checked' : '') + (canMode ? '' : ' disabled') + ' aria-label="' + w + ' ' + ['read', 'write', 'execute'][bits[r].indexOf(b)] + '"></td>'; }).join('') + '</tr>';
        }).join('') + '</table>';
        var special = [[2048, 'Set user ID'], [1024, 'Set group ID'], [512, 'Sticky']].map(function (x) {
            return '<label style="margin-right:12px"><input type="checkbox" data-bit="' + x[0] + '"' + (i.mode & x[0] ? ' checked' : '') + (canMode ? '' : ' disabled') + '> ' + x[1] + '</label>';
        }).join('');
        var pick = function (id, list, cur) {
            if (!can) return '<div>' + esc(cur) + '</div>';
            if (list.indexOf(cur) < 0) list = [cur].concat(list);
            return '<select id="' + id + '">' + list.map(function (u) { return '<option' + (u === cur ? ' selected' : '') + '>' + esc(u) + '</option>'; }).join('') + '</select>';
        };
        var type = i.kind + (link ? ' to <span class="fbx-mono">' + esc(i.target) + '</span> (' + esc(i.targetKind) + ')' : '');
        var inside = i.inside ? i.inside.files + ' file' + (i.inside.files === 1 ? '' : 's') + ', ' + i.inside.folders + ' folder' + (i.inside.folders === 1 ? '' : 's') + ', ' +
            fmtSize(i.inside.size, false) + ' (' + fmtSize(i.inside.size, true) + ' bytes), ' + fmtSize(i.inside.disk, false) + ' on disk' +
            (i.inside.partial ? ' - at least: still counting after 4 seconds, so stopped' : '') : '';
        var body = '<div class="fbx-info">' +
            '<span>Name</span><div><b>' + esc(i.name) + '</b></div>' +
            '<span>Where</span><div>' + esc(S.loc.label + ' › ' + (i.path || '')) + (i.real ? '<div class="fbx-mono">' + esc(i.real) + '</div>' : '') + '</div>' +
            '<span>Type</span><div>' + type + '</div>' +
            (i.kind === 'folder' ? '<span>Inside</span><div>' + inside + '</div>' :
                '<span>Size</span><div>' + fmtSize(i.size, false) + ' (' + fmtSize(i.size, true) + ' bytes)</div>' +
                '<span>On disk</span><div>' + (i.disk === null ? '-' : fmtSize(i.disk, false) + ' (' + fmtSize(i.disk, true) + ' bytes)') + '</div>') +
            '<span>Modified</span><div>' + fmtDateS(i.mtime) + '</div>' +
            '<span>Changed</span><div>' + fmtDateS(i.ctime) + ' <span class="fbx-hint">(rights, owner or contents)</span></div>' +
            '<span>Accessed</span><div>' + fmtDateS(i.atime) + '</div>' +
            '<span>Owner</span>' + pick('fbx-i-own', (i.owners || []).slice(), i.owner) +
            '<span>Group</span>' + pick('fbx-i-grp', (i.groups || []).slice(), i.group) +
            '<span>Rights</span><div><div style="display:flex;align-items:center;gap:10px;margin-bottom:4px"><span class="fbx-mono" id="fbx-i-str">' + esc(i.perms) + '</span>' +
                '<input type="text" class="fbx-oct" id="fbx-i-oct" value="' + oct(i.mode) + '"' + (canMode ? '' : ' disabled') + ' aria-label="Rights as a number" maxlength="4"></div>' + table +
                '<div style="margin-top:6px">' + special + '</div>' + (link && can ? '<div class="fbx-hint">The rights of a link itself cannot be changed - change them on the file it points to.</div>' : '') + '</div>' +
            '</div>' +
            (can && i.kind === 'folder' ? '<label><input type="checkbox" id="fbx-i-rec"> Also change everything inside</label>' : '') +
            (!can ? '<div class="fbx-hint">Only administrators can change rights and owners.</div>' : '') +
            '<div class="fbx-err" id="fbx-i-err"></div>';
        var mode = i.mode;
        var d = modal({ title: 'Info: ' + i.name, body: body,
            buttons: can ? [{ label: 'Close', value: null }, { label: 'Apply', cls: 'fbx-pri', action: function (m) { apply(m); return false; } }] : [{ label: 'Close', cls: 'fbx-pri' }],
            onKey: function (e) { if (e.key === 'F9') { e.preventDefault(); d.close(); } } });
        var m = d.el, octIn = m.querySelector('#fbx-i-oct');
        function show() {
            m.querySelectorAll('[data-bit]').forEach(function (c) { c.checked = !!(mode & +c.getAttribute('data-bit')); });
            var t = i.perms.charAt(0), c = 'rwxrwxrwx';
            for (var k = 0; k < 9; k++) t += mode & (256 >> k) ? c.charAt(k) : '-';
            if (mode & 2048) t = t.slice(0, 3) + (mode & 64 ? 's' : 'S') + t.slice(4);
            if (mode & 1024) t = t.slice(0, 6) + (mode & 8 ? 's' : 'S') + t.slice(7);
            if (mode & 512) t = t.slice(0, 9) + (mode & 1 ? 't' : 'T');
            m.querySelector('#fbx-i-str').textContent = t;
        }
        m.addEventListener('change', function (e) {
            var b = e.target.getAttribute && e.target.getAttribute('data-bit');
            if (!b) return;
            mode = e.target.checked ? mode | +b : mode & ~+b;
            octIn.value = oct(mode);
            show();
        });
        octIn.addEventListener('input', function () {
            if (/^[0-7]{3,4}$/.test(octIn.value)) { mode = parseInt(octIn.value, 8); show(); octIn.style.borderColor = ''; }
            else octIn.style.borderColor = '#b3261e';
        });
        show();
        function apply(m) {
            var own = m.querySelector('#fbx-i-own'), grp = m.querySelector('#fbx-i-grp'), rec = m.querySelector('#fbx-i-rec');
            var req = { loc: S.loc.id, path: S.path, name: i.name, recursive: !!(rec && rec.checked) };
            if (!/^[0-7]{3,4}$/.test(octIn.value)) { m.querySelector('#fbx-i-err').textContent = 'Rights are 3 or 4 digits from 0 to 7, like 0755.'; return; }
            if (canMode && (mode !== i.mode || req.recursive)) req.mode = oct(mode);
            if (own && (own.value !== i.owner || req.recursive)) req.owner = own.value;
            if (grp && (grp.value !== i.group || req.recursive)) req.group = grp.value;
            if (req.mode === undefined && req.owner === undefined && req.group === undefined) { d.close(); return; }
            m.querySelector('#fbx-i-err').textContent = req.recursive ? 'Changing everything inside...' : '';
            api('chattr', req).then(function (r) {
                if (!r.ok) { m.querySelector('#fbx-i-err').textContent = r.error; return; }
                refresh();
                d.close(1);
            });
        }
    }

    // --- window: docked / floating / full screen ------------------------------------------------------------
    function setWindow(mode, nosave) {
        var w = $('fbx');
        w.classList.remove('fbx-docked', 'fbx-floating', 'fbx-full');
        w.classList.add('fbx-' + mode);
        if (mode === 'floating') {
            var f = S.set.float, vw = window.innerWidth, vh = window.innerHeight;
            var W = Math.min(f.w, vw - 20), H = Math.min(f.h, vh - 20);
            w.style.left = Math.max(0, Math.min(f.x, vw - W)) + 'px'; w.style.top = Math.max(0, Math.min(f.y, vh - H)) + 'px';
            w.style.width = W + 'px'; w.style.height = H + 'px';
        } else { w.style.left = w.style.top = w.style.width = w.style.height = ''; }
        S.set.window = mode;
        var modes = S.standalone ? [['docked', 'Page', 'dock'], ['floating', 'Floating', 'float'], ['full', 'Full screen', 'full']] : [['docked', 'Dashboard', 'dock'], ['floating', 'Floating', 'float'], ['full', 'Full screen', 'full']];
        $('fbx-modes').innerHTML = modes.map(function (m) { return '<button type="button" data-mode="' + m[0] + '" aria-pressed="' + (m[0] === mode) + '">' + svg(m[2], 14) + m[1] + '</button>'; }).join('');
        if (!nosave) saveSettings();
        if (S.list) render(curName());                                    // the dashboard pane shows fewer columns
        setTimeout(scrollToCur, 0);
    }
    function dragFloat(e, resize) {
        if (S.set.window !== 'floating') return;
        if (!resize && e.target.closest('button, input, .fbx-seg, .fbx-user')) return;
        e.preventDefault();
        var w = $('fbx'), r = w.getBoundingClientRect(), x0 = e.clientX, y0 = e.clientY;
        var move = function (ev) {
            if (resize) { w.style.width = Math.max(480, r.width + ev.clientX - x0) + 'px'; w.style.height = Math.max(320, r.height + ev.clientY - y0) + 'px'; }
            else { w.style.left = Math.max(0, Math.min(window.innerWidth - 80, r.left + ev.clientX - x0)) + 'px'; w.style.top = Math.max(0, Math.min(window.innerHeight - 40, r.top + ev.clientY - y0)) + 'px'; }
        };
        var up = function () {
            document.removeEventListener('mousemove', move); document.removeEventListener('mouseup', up);
            var b = w.getBoundingClientRect();
            S.set.float = { x: Math.round(b.left), y: Math.round(b.top), w: Math.round(b.width), h: Math.round(b.height) };
            saveSettings();
        };
        document.addEventListener('mousemove', move); document.addEventListener('mouseup', up);
    }

    // --- events -------------------------------------------------------------------------------------------
    function rowIndex(el) { var r = el.closest('.fbx-row'); if (!r) return null; var rows = Array.prototype.indexOf.call($('fbx-grid').querySelectorAll('.fbx-row'), r); return rows; }
    function bind() {
        $('fbx-back').innerHTML = svg('back'); $('fbx-fwd').innerHTML = svg('fwd'); $('fbx-up').innerHTML = svg('up');
        $('fbx-refresh').innerHTML = svg('refresh'); $('fbx-settings').innerHTML = svg('gear');
        $('fbx-back').onclick = function () { histGo(S.back, S.fwd); };
        $('fbx-fwd').onclick = function () { histGo(S.fwd, S.back); };
        $('fbx-up').onclick = goUp;
        $('fbx-refresh').onclick = function () { refresh(); pollJobs(); };
        $('fbx-settings').onclick = settingsDlg;
        $('fbx-hidden').onclick = function () { S.set.hidden = !S.set.hidden; saveSettings(); drawLocs(); render(curName()); };
        $('fbx-filter').addEventListener('input', function () { S.filter = this.value; S.cur = 0; render(); });
        $('fbx-filter').addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { this.value = ''; S.filter = ''; render(); $('fbx-panel').focus(); }
            if (e.key === 'Enter' || e.key === 'ArrowDown') { e.preventDefault(); $('fbx-panel').focus(); }
            e.stopPropagation();
        });
        $('fbx-locs').onclick = function (e) { var b = e.target.closest('[data-id]'); if (b) go(b.getAttribute('data-id'), ''); };
        $('fbx-path').onclick = function (e) { var b = e.target.closest('[data-p]'); if (b) go(S.loc.id, b.getAttribute('data-p')); };
        $('fbx-keys').onclick = function (e) { var b = e.target.closest('[data-cmd]'); if (b && !b.disabled) { $('fbx-panel').focus({ preventScroll: true }); cmd(b.getAttribute('data-cmd')); } };
        $('fbx-modes').onclick = function (e) { var b = e.target.closest('[data-mode]'); if (b) setWindow(b.getAttribute('data-mode')); };
        $('fbx-job').onclick = function (e) {
            var b = e.target.closest('[data-stop]');
            if (!b) return;
            var id = b.getAttribute('data-stop');
            if (id === 'up') { if (S.uploads) S.uploads.stop = true; }
            else api('job_cancel', { id: id }).then(function () { pollJobs(); });
        };
        $('fbx-signout').onclick = function () { api('signout').then(function () { location.reload(); }); };
        $('fbx-file').onchange = function () { upload(this.files); this.value = ''; };
        $('fbx-head').addEventListener('mousedown', function (e) { dragFloat(e, false); });
        $('fbx-head').addEventListener('dblclick', function (e) { if (S.set.window === 'floating' && !e.target.closest('button')) setWindow('full'); });
        $('fbx-grip').addEventListener('mousedown', function (e) { dragFloat(e, true); });

        var grid = $('fbx-grid');
        grid.addEventListener('click', function (e) {
            var s = e.target.closest('[data-sort]');
            if (s) {
                var k = s.getAttribute('data-sort');
                S.sort = { k: k, d: S.sort.k === k ? -S.sort.d : 1 };
                render(curName());
                return;
            }
            var i = rowIndex(e.target);
            if (i === null) return;
            var it = itemAt(i);
            if (e.shiftKey && it) {                                   // Shift+click: open in a new tab
                e.preventDefault();
                if (it.d) window.open(BASE + 'index.php' + (S.as ? '?as=' + encodeURIComponent(S.as) : '') + '#' + encodeURIComponent(S.loc.id) + ':' + encodeURIComponent((S.path ? S.path + '/' : '') + it.n), '_blank', 'noopener');
                else window.open(dlUrl([it.n], true), '_blank', 'noopener');
                return;
            }
            setCur(i);
            if (e.target.tagName === 'INPUT' && it) { e.target.checked = !e.target.checked; toggleTick(it.n); }
            $('fbx-panel').focus({ preventScroll: true });
        });
        grid.addEventListener('dblclick', function (e) {
            var i = rowIndex(e.target);
            if (i === null || e.shiftKey || e.target.tagName === 'INPUT') return;
            openItem(itemAt(i), S.set.dblclick);
        });
        grid.addEventListener('mousedown', function (e) {
            var h = e.target.closest('[data-rs]');
            if (!h) return;
            e.preventDefault();
            var k = h.getAttribute('data-rs'), cell = h.parentNode, w0 = cell.getBoundingClientRect().width, x0 = e.clientX;
            var mv = function (ev) {
                S.set.widths[k] = Math.max(40, Math.round(w0 + ev.clientX - x0));
                grid.style.setProperty('--fbx-cols', colTemplate(shownCols(), rowMetrics(), docked()));
            };
            var up = function () { document.removeEventListener('mousemove', mv); document.removeEventListener('mouseup', up); saveSettings(); };
            document.addEventListener('mousemove', mv); document.addEventListener('mouseup', up);
        });

        $('fbx-list').addEventListener('contextmenu', function (e) {
            e.preventDefault();
            var i = rowIndex(e.target);
            if (i !== null && i >= 0) {
                var it = itemAt(i);
                if (it && !S.ticked[it.n] && tickedNames().length) { S.ticked = {}; render(it.n); }        // right-click on an unticked row: that row
                else setCur(i);
            }
            ctxMenu(e.clientX, e.clientY, i === null || i < 0);         // below the rows: only what is for the folder (Paste)
        });
        var ctx = $('fbx-ctx');
        ctx.addEventListener('click', function (e) { var b = e.target.closest('[data-ctx]'); if (b) { var c = b.getAttribute('data-ctx'); ctxClose(); cmd(c); } });
        ctx.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        ctx.addEventListener('keydown', function (e) {
            var items = Array.prototype.slice.call(ctx.querySelectorAll('button')), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') ctxClose();
            else if (e.key === 'ArrowDown') items[(i + 1) % items.length].focus();
            else if (e.key === 'ArrowUp') items[(i - 1 + items.length) % items.length].focus();
            else if (e.key === 'Home') items[0].focus();
            else if (e.key === 'End') items[items.length - 1].focus();
            else if (e.key === 'Tab') ctxClose();
            else return;
            e.preventDefault(); e.stopPropagation();
        });
        document.addEventListener('mousedown', function (e) { if (!ctx.hidden && !ctx.contains(e.target)) ctx.hidden = true; }, true);
        window.addEventListener('blur', function () { ctx.hidden = true; });
        window.addEventListener('resize', function () { ctx.hidden = true; });
        $('fbx-list').addEventListener('scroll', function () { ctx.hidden = true; });

        var panel = $('fbx-panel');
        panel.addEventListener('keydown', function (e) {
            if (e.target !== panel || modalStack.length) return;
            var k = e.key, total = S.view.length + (S.path ? 1 : 0), page = Math.max(1, Math.floor($('fbx-list').clientHeight / rowMetrics().row) - 1), it = itemAt(S.cur);
            var handled = true;
            if (k === 'ArrowDown') setCur(S.cur + 1);
            else if (k === 'ArrowUp') setCur(S.cur - 1);
            else if (k === 'PageDown') setCur(S.cur + page);
            else if (k === 'PageUp') setCur(S.cur - page);
            else if (k === 'Home') setCur(0);
            else if (k === 'End') setCur(total - 1);
            else if (k === 'Enter') openItem(it, 'view');
            else if (k === 'Backspace') goUp();
            else if (k === 'ArrowLeft' && e.altKey) histGo(S.back, S.fwd);
            else if (k === 'ArrowRight' && e.altKey) histGo(S.fwd, S.back);
            else if (k === ' ' || k === 'Insert') { if (it) toggleTick(it.n); setCur(S.cur + 1); }
            else if ((e.ctrlKey || e.metaKey) && (k === 'a' || k === 'A')) {
                var all = S.view.every(function (x) { return S.ticked[x.n]; });
                S.ticked = {};
                if (!all) S.view.forEach(function (x) { S.ticked[x.n] = 1; });
                render(curName());
            }
            else if ((e.ctrlKey || e.metaKey) && (k === 'r' || k === 'R')) refresh();
            else if ((e.ctrlKey || e.metaKey) && (k === 'c' || k === 'C')) cmd('copyc');
            else if ((e.ctrlKey || e.metaKey) && (k === 'x' || k === 'X')) cmd('cut');
            else if ((e.ctrlKey || e.metaKey) && (k === 'v' || k === 'V')) cmd('paste');
            else if (k === 'ContextMenu' || (k === 'F10' && e.shiftKey)) {
                var row = $('fbx-grid').querySelectorAll('.fbx-row')[S.cur], rc = row && row.children[1] ? row.children[1].getBoundingClientRect() : $('fbx-list').getBoundingClientRect();
                ctxMenu(rc.left + 30, rc.bottom);
            }
            else if (k === 'Escape' && S.clip) { S.clip = null; render(curName()); }
            else if (k === 'F2') cmd('rename');
            else if (k === 'F3') cmd('view');
            else if (k === 'F4') cmd('edit');
            else if (k === 'F5') cmd('copy');
            else if (k === 'F6') cmd('move');
            else if (k === 'F7') cmd('mkdir');
            else if (k === 'F8' || k === 'Delete') cmd('delete');
            else if (k === 'F9') cmd('info');
            else if (k === 'Escape' && S.set.window === 'full') setWindow('docked');
            else if (k.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {        // type to jump to a name
                var now = Date.now();
                S.typed = (now - (S.typedT || 0) < 900 ? (S.typed || '') : '') + k.toLowerCase();
                S.typedT = now;
                for (var i = 0; i < S.view.length; i++) if (S.view[i].n.toLowerCase().indexOf(S.typed) === 0) { setCur(i + (S.path ? 1 : 0)); break; }
            }
            else handled = false;
            if (handled) e.preventDefault();
        });
        var shift = function (e) { $('fbx').classList.toggle('fbx-shift', e.shiftKey); };
        document.addEventListener('keydown', shift);
        document.addEventListener('keyup', shift);
        window.addEventListener('blur', function () { $('fbx').classList.remove('fbx-shift'); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && S.set && S.set.window === 'full' && !modalStack.length && document.activeElement && $('fbx').contains(document.activeElement)) setWindow('docked');
        });

        // drag and drop from the computer: upload
        var depth = 0;
        panel.addEventListener('dragenter', function (e) { if (!e.dataTransfer || Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') < 0) return; depth++; if (S.loc && S.loc.access === 'rw') $('fbx-drop').classList.add('fbx-show'); });
        panel.addEventListener('dragleave', function () { if (--depth <= 0) { depth = 0; $('fbx-drop').classList.remove('fbx-show'); } });
        panel.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) e.preventDefault(); });
        panel.addEventListener('drop', function (e) {
            depth = 0;
            $('fbx-drop').classList.remove('fbx-show');
            if (!e.dataTransfer || !e.dataTransfer.files.length) return;
            e.preventDefault();
            if (!S.loc || S.loc.access !== 'rw') return alertBox('Upload', 'You can only read "' + S.loc.label + '".');
            if (rootTop()) return alertBox('Upload', 'The top of the system (/) is protected. Open a folder first.');
            upload(e.dataTransfer.files);
        });
        window.addEventListener('beforeunload', function (e) { if (S.uploads) { e.preventDefault(); e.returnValue = ''; } });
    }

    // --- start -----------------------------------------------------------------------------------------------
    function showSignIn(msg) {
        $('fbx').style.display = 'none';
        if (!S.standalone) {
            var el = $('fbx-signin');
            el.classList.add('fbx-show');
            el.innerHTML = '<h1>' + FB_TITLE + '</h1><div>' + esc(msg || 'Your dashboard login has expired. Please log in to the dashboard again.') + '</div>';
            return;
        }
        $('fbx-signin').classList.add('fbx-show');
        if (msg) $('fbx-se').textContent = msg;
        setTimeout(function () { $('fbx-su').focus(); }, 0);
    }
    var FB_TITLE = <?php echo json_encode(FB_NAME); ?>;
    function signIn() {
        var u = $('fbx-su').value.trim(), p = $('fbx-sp').value;
        if (!u || !p) { $('fbx-se').textContent = 'Enter your user name and password.'; return; }
        $('fbx-sb').disabled = true;
        $('fbx-se').textContent = '';
        api('signin', { user: u, pass: p }).then(function (r) {
            $('fbx-sb').disabled = false;
            if (!r.ok) { $('fbx-se').textContent = r.error; $('fbx-sp').select(); return; }
            $('fbx-sp').value = '';
            $('fbx-signin').classList.remove('fbx-show');
            start();
        });
    }
    function levelText(u) {
        if (u.admin) return 'administrator · full access';
        var n = u.rw + u.ro, a = [];
        if (!n) return 'no shares';
        if (u.rw) a.push(u.rw + ' read/write');
        if (u.ro) a.push(u.ro + ' read only');
        return n + ' share' + (n === 1 ? '' : 's') + ': ' + a.join(', ');
    }
    function drawUser() {
        var r = S.me, acting = r.user !== r.real;
        var rw = S.locs.filter(function (l) { return l.kind === 'share' && l.access === 'rw'; }).length;
        var ro = S.locs.filter(function (l) { return l.kind === 'share' && l.access !== 'rw'; }).length;
        $('fbx-user').classList.toggle('fbx-as', acting);
        $('fbx-who').innerHTML = acting ? 'working as <b>' + esc(r.user) + '</b>' : '<b>' + esc(r.user) + '</b>';
        $('fbx-badge').textContent = levelText({ admin: r.admin, rw: rw, ro: ro });
        $('fbx-badge').className = 'fbx-badge' + (r.admin ? ' fbx-admin' : '');
        $('fbx-userbtn').disabled = !r.realAdmin;
        $('fbx-userbtn').title = r.realAdmin ? 'Work as another NAS user, with their rights' : '';
        $('fbx-caret').hidden = !r.realAdmin;
        $('fbx-signout').hidden = r.how !== 'app';
    }
    function userMenu(open) {
        var m = $('fbx-menu');
        if (open === undefined) open = m.hidden;
        $('fbx-userbtn').setAttribute('aria-expanded', String(!!open));
        if (!open) { m.hidden = true; return; }
        m.innerHTML = '<div class="fbx-mh">Work as - with that user\'s rights</div>' + S.me.users.map(function (u) {
            return '<button type="button" role="menuitem" data-as="' + esc(u.user) + '"><i>' + (u.user === S.me.user ? '✓' : '') + '</i><b>' + esc(u.user) +
                (u.user === S.me.real ? ' (you)' : '') + '</b><small>' + esc(levelText(u)) + '</small></button>';
        }).join('');
        m.hidden = false;
        var cur = m.querySelector('[data-as="' + S.me.user.replace(/"/g, '') + '"]') || m.querySelector('button');
        if (cur) cur.focus();
    }
    function switchAs(u) {
        userMenu(false);
        var as = u === S.me.real ? '' : u;
        if (as === S.as) return;
        if (S.uploads) return alertBox('Upload', 'Wait for the upload to finish first.');
        S.as = as;
        S.back = []; S.fwd = []; S.ticked = {}; S.clip = null;
        start(true);
    }
    function start(keepPlace) {
        return api('whoami').then(function (r) {
            if (!r.ok) {
                if (S.as) { var bad = S.as; S.as = ''; alertBox('Work as', r.error || ('Cannot work as ' + bad)); return start(keepPlace); }
                showSignIn(r.error); return;
            }
            if (!r.user) { showSignIn(''); return; }
            S.me = r; S.set = r.settings; S.locs = r.locations;
            if (r.maxPiece) S.chunk = Math.min(S.chunk, r.maxPiece);
            applyFont();
            if (r.missing && r.missing.length && !S.warned) {
                S.warned = true;
                alertBox('PHP on this NAS', 'This NAS\'s PHP does not have these functions, which the File Browser uses: ' + r.missing.join(', ') +
                    '.\nWhat needs them will not work. Please tell the developer.');
            }
            $('fbx').style.display = '';
            if (!S.bound) { bind(); S.bound = true; }
            drawUser();
            if (!keepPlace) setWindow(S.set.window || 'docked', true);
            var here = keepPlace && S.loc ? { loc: S.loc.id, path: S.path } : null;
            S.loc = null;
            drawLocs();
            if (!S.locs.length) {
                S.list = null; S.items = []; S.view = [];
                $('fbx-grid').innerHTML = '<div class="fbx-empty" style="grid-column:1/-1">' + (S.as ? esc(S.as) + ' has no access to any share on this NAS.' : 'You have no access to any share on this NAS.') + '</div>';
                $('fbx-path').innerHTML = ''; $('fbx-note').hidden = true; drawKeys();
                return;
            }
            var want = null;
            var m = S.standalone && !keepPlace && location.hash.match(/^#([^:]*):(.*)$/);
            if (here) want = here;
            else if (m) want = { loc: decodeURIComponent(m[1]), path: decodeURIComponent(m[2]) };
            else if (S.set.start === 'last' && S.set.last && S.set.last.loc) want = S.set.last;
            else if (S.set.start !== 'last') want = { loc: S.set.start, path: '' };
            var first = S.locs.filter(function (l) { return l.kind === 'share'; })[0] || S.locs[0];
            var p = want && locById(want.loc) ? go(want.loc, want.path, { nohist: true, quiet: true }) : Promise.resolve(false);
            p.then(function (ok) { if (!ok) go(first.id, '', { nohist: true }); $('fbx-panel').focus({ preventScroll: true }); });
            pollJobs();
        });
    }
    function init(standalone) {
        S.standalone = !!standalone;
        if (S.standalone) {
            $('fbx').classList.add('fbx-standalone');
            var q = location.search.match(/[?&]as=([^&]*)/);
            if (q) S.as = decodeURIComponent(q[1]);
        }
        $('fbx-sb').onclick = signIn;
        $('fbx-sp').addEventListener('keydown', function (e) { if (e.key === 'Enter') signIn(); });
        $('fbx-su').addEventListener('keydown', function (e) { if (e.key === 'Enter') $('fbx-sp').focus(); });
        $('fbx-userbtn').onclick = function () { userMenu(); };
        $('fbx-menu').onclick = function (e) { var b = e.target.closest('[data-as]'); if (b) switchAs(b.getAttribute('data-as')); };
        $('fbx-menu').addEventListener('keydown', function (e) {
            var items = Array.prototype.slice.call($('fbx-menu').querySelectorAll('button')), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { userMenu(false); $('fbx-userbtn').focus(); }
            else if (e.key === 'ArrowDown' && items.length) items[(i + 1) % items.length].focus();
            else if (e.key === 'ArrowUp' && items.length) items[(i - 1 + items.length) % items.length].focus();
            else return;
            e.preventDefault(); e.stopPropagation();
        });
        document.addEventListener('mousedown', function (e) { if (!$('fbx-menu').hidden && !e.target.closest('#fbx-user')) userMenu(false); });
        start();
    }
    return { init: init, _state: S };
})();
function page_load() { FBX.init(false); }
<?php if (!$fragment): ?>
document.addEventListener('DOMContentLoaded', function () { FBX.init(true); });
<?php endif; ?>
</script>
<?php if (!$fragment) echo '</body></html>'; ?>
