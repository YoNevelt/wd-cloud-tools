<?php
// File Browser - the page. Inside the dashboard (Apps -> File Browser -> Configure) it is loaded into the app
// pane and page_load() starts it; opened directly (/apps/filebrowser/) it is a page of its own with a sign-in
// form, for NAS users who cannot use the dashboard.
ini_set('display_errors', '0');
require __DIR__ . '/lib.php';
// PHP may still have older copies of these files in its cache right after an update: then drop them
if (!defined('FB_BUILD') || FB_BUILD !== 29) {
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
#fbx { position: relative; display: flex; flex-direction: column; gap: 10px; background: #fff; }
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
#fbx .fbx-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; }
#fbx .fbx-gbar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
#fbx .fbx-gbar .fbx-tbtn { display: inline-flex; align-items: center; gap: 6px; }
#fbx .fbx-panes { flex: 1; min-height: 0; display: flex; gap: 8px; }
#fbx .fbx-panel { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; border: 1px solid #c9d2d8; border-radius: 3px; outline: none; position: relative; }
#fbx .fbx-panel[hidden] { display: none; }
#fbx .fbx-panel:focus-within { border-color: #7fb3d5; }
#fbx.fbx-dual .fbx-panel.fbx-act { border-color: #0067a6; box-shadow: 0 0 0 1px #0067a6; }
#fbx .fbx-tabs { display: flex; align-items: stretch; gap: 2px; min-height: 28px; padding: 3px 6px 0; background: #f7f9fa; border-bottom: 1px solid #dde3e7; overflow-x: auto; }
#fbx .fbx-tab { display: flex; align-items: center; gap: 5px; max-width: 220px; border: 1px solid #dde3e7; border-bottom: 0; border-radius: 4px 4px 0 0; background: #eef2f4; padding: 2px 6px 2px 10px; cursor: pointer; white-space: nowrap; font-size: 12px; }
#fbx .fbx-tab span { overflow: hidden; text-overflow: ellipsis; }
#fbx .fbx-tab.fbx-on { background: #fff; border-color: #c9d2d8; font-weight: 600; margin-bottom: -1px; }
#fbx .fbx-tab i { font-style: normal; color: #6b7a84; padding: 0 3px; border-radius: 3px; }
#fbx .fbx-tab i:hover { background: #dde3e7; color: #2b3135; }
#fbx .fbx-qf { display: flex; align-items: center; gap: 8px; padding: 4px 8px; border-top: 1px solid #dde3e7; background: #fffbe6; }
#fbx .fbx-qf[hidden] { display: none; }
#fbx .fbx-qf input { flex: 1; min-width: 60px; height: 26px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 8px; background: #fff; }
#fbx .fbx-jobline { display: flex; align-items: center; gap: 8px; min-width: 0; padding: 4px 8px; border: 1px solid #dde3e7; border-radius: 3px; background: #f7f9fa; font-size: 12px; }
#fbx .fbx-jobline:empty { display: none; }
#fbx .fbx-toast { position: absolute; left: 50%; bottom: 60px; transform: translateX(-50%); z-index: 30; max-width: 80%; background: #2b3135; color: #fff; padding: 8px 14px; border-radius: 4px; box-shadow: 0 6px 20px rgba(0, 0, 0, .25); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx .fbx-toast[hidden] { display: none; }
#fbx .fbx-locs .fbx-favh { margin-top: 12px; }
#fbx .fbx-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 7px; border-bottom: 1px solid #dde3e7; background: #f7f9fa; }
#fbx .fbx-ib { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #c9d2d8; background: #fff; border-radius: 3px; cursor: pointer; padding: 0; }
#fbx .fbx-ib:disabled { opacity: .4; cursor: default; }
#fbx .fbx-tbtn { height: 30px; border: 1px solid #c9d2d8; background: #fff; border-radius: 3px; padding: 0 10px; cursor: pointer; }
#fbx .fbx-tbtn[aria-pressed="true"] { background: #0067a6; color: #fff; border-color: #0067a6; }
#fbx #fbx-wgetb { position: relative; }
#fbx .fbx-dlbadge[hidden] { display: none; }
#fbx .fbx-dlbadge { position: absolute; top: -9px; right: -8px; z-index: 3; background: #0067a6; color: #fff; border: 1px solid #fff; border-radius: 9px; padding: 0 6px;
    font-size: 10.5px; line-height: 15px; font-weight: 600; white-space: nowrap; pointer-events: none; box-shadow: 0 1px 3px rgba(20, 40, 55, .35); }
#fbx .fbx-dlbadge .fbx-b-stop { color: #ffc266; }
#fbx .fbx-dlbadge .fbx-b-ok { color: #a8f0b8; }
#fbx .fbx-dlbadge .fbx-b-err { color: #ffb0a8; }
#fbx .fbx-path { flex: 1 1 240px; min-width: 0; height: 30px; display: flex; align-items: center; gap: 2px; border: 1px solid #c9d2d8; background: var(--t-pbg); color: var(--t-ptext); border-radius: 3px; padding: 0 8px; overflow: hidden; white-space: nowrap; }
#fbx .fbx-path button { border: 0; background: none; color: var(--t-ptext); cursor: pointer; padding: 2px 3px; }
#fbx .fbx-path .fbx-real { margin-left: auto; padding-left: 10px; color: var(--t-ptext); opacity: .7; font-family: Consolas, monospace; font-size: 12px; overflow: hidden; text-overflow: ellipsis; }
#fbx.fbx-dual .fbx-panel:not(.fbx-act) .fbx-path { background: var(--t-pinbg); color: var(--t-pintext); }
#fbx.fbx-dual .fbx-panel:not(.fbx-act) .fbx-path button, #fbx.fbx-dual .fbx-panel:not(.fbx-act) .fbx-path .fbx-real { color: var(--t-pintext); }
#fbx.fbx-dual .fbx-panel:not(.fbx-act) .fbx-list { filter: brightness(var(--t-dim)); }
#fbx .fbx-note { padding: 6px 6px 6px 12px; background: #fff7e6; border-bottom: 1px solid #f0dcb0; color: #7a5200; font-size: 12px; display: flex; align-items: flex-start; gap: 8px; }
#fbx .fbx-note[hidden] { display: none; }
#fbx .fbx-note > span { flex: 1; min-width: 0; }
#fbx .fbx-note button { flex: none; border: 0 !important; background: none !important; box-shadow: none !important; color: #7a5200; cursor: pointer; font: inherit; padding: 0 4px; text-decoration: underline; white-space: nowrap; }
#fbx .fbx-note .fbx-nx { text-decoration: none; font-size: 16px; line-height: 14px; border-radius: 3px; }
#fbx .fbx-note .fbx-nx:hover { background: #f5e3bd !important; }
#fbx .fbx-list { flex: 1; min-height: 120px; overflow: auto; position: relative; background: var(--t-bg); }
#fbx .fbx-grid { display: grid; grid-template-columns: var(--fbx-cols); min-width: max-content; }
#fbx .fbx-grid.fbx-fit { min-width: 0; }
#fbx .fbx-grid.fbx-fit .fbx-rs { display: none; }
#fbx .fbx-th { position: sticky; top: 0; z-index: 2; background: #eef2f4; border-bottom: 1px solid #c9d2d8; }
#fbx .fbx-th button { position: relative; width: 100%; height: 30px; border: 0; background: transparent; padding: 0 8px; text-align: left; font-weight: 600; color: #3d474d; cursor: pointer; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
#fbx .fbx-th button.fbx-r { text-align: right; }
#fbx .fbx-th .fbx-rs { position: absolute; top: 0; right: 0; width: 6px; height: 30px; cursor: col-resize; z-index: 3; }
#fbx .fbx-row { cursor: default; }
#fbx .fbx-row > div { display: flex; align-items: center; padding: 0 8px; height: var(--fbx-rowh); border-bottom: 1px solid var(--t-line); white-space: nowrap; overflow: hidden; color: var(--t-text); background: var(--t-bg); }
#fbx .fbx-row.fbx-alt > div { background: var(--t-bg2); }
#fbx .fbx-row > div.fbx-r { justify-content: flex-end; font-variant-numeric: tabular-nums; }
#fbx .fbx-row > div.fbx-c { justify-content: center; padding: 0; }
#fbx .fbx-row > div.fbx-mono { font-family: Consolas, monospace; font-size: 12px; }
#fbx .fbx-row.fbx-dot > div { opacity: .72; }
#fbx .fbx-row > div, #fbx .fbx-row > div span { font-family: var(--fbx-ff) !important; font-size: var(--fbx-fs); font-weight: var(--fbx-fw); font-style: var(--fbx-fst); }
#fbx .fbx-row .fbx-n { gap: 7px; }
#fbx .fbx-row svg { width: var(--fbx-ico); height: var(--fbx-ico); flex: none; }
#fbx .fbx-row input[type=checkbox] { width: var(--fbx-cb); height: var(--fbx-cb); margin: 0; }
#fbx .fbx-row .fbx-n span { overflow: hidden; text-overflow: ellipsis; }
#fbx .fbx-row.fbx-dir .fbx-n span { font-weight: 700; }
#fbx .fbx-colors .fbx-k-exe .fbx-n span, #fbx .fbx-colors .fbx-k-exe .fbx-e { color: var(--t-kexe); }
#fbx .fbx-colors .fbx-k-script .fbx-n span, #fbx .fbx-colors .fbx-k-script .fbx-e { color: var(--t-kscript); }
#fbx .fbx-colors .fbx-k-media .fbx-n span, #fbx .fbx-colors .fbx-k-media .fbx-e { color: var(--t-kmedia); }
#fbx .fbx-colors .fbx-k-doc .fbx-n span, #fbx .fbx-colors .fbx-k-doc .fbx-e { color: var(--t-kdoc); }
/* ticked (marked) rows, the cursor - after the type colours, so they win */
#fbx .fbx-grid .fbx-row.fbx-tick > div, #fbx .fbx-grid .fbx-row.fbx-tick > div span { background: var(--t-markbg); color: var(--t-mark); }
#fbx.fbx-inv .fbx-row.fbx-tick > div, #fbx.fbx-inv .fbx-row.fbx-tick > div span { background: var(--t-mark); color: var(--t-bg); }
#fbx.fbx-frame .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div { box-shadow: inset 0 1px 0 var(--t-cur), inset 0 -1px 0 var(--t-cur); }
#fbx.fbx-frame .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div:first-child { box-shadow: inset 2px 1px 0 var(--t-cur), inset 0 -1px 0 var(--t-cur); }
#fbx.fbx-fill .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div, #fbx.fbx-fill .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div span { background: var(--t-cur); color: var(--t-curtext); }
#fbx.fbx-fill.fbx-bord .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div { box-shadow: inset 0 1px 0 var(--t-border), inset 0 -1px 0 var(--t-border); }
#fbx.fbx-fill.fbx-bord .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div:first-child { box-shadow: inset 1px 1px 0 var(--t-border), inset 0 -1px 0 var(--t-border); }
#fbx.fbx-fill.fbx-bord .fbx-panel:not(.fbx-in) .fbx-row.fbx-cur > div:last-child { box-shadow: inset -1px 1px 0 var(--t-border), inset 0 -1px 0 var(--t-border); }
/* the inactive panel (Dual): a mark on its cursor row; filled and its marks coloured with "inactive selection colours" */
#fbx .fbx-in .fbx-row.fbx-cur > div:first-child { box-shadow: inset 2px 0 0 var(--t-incur); }
#fbx.fbx-insel .fbx-in .fbx-row.fbx-cur > div, #fbx.fbx-insel .fbx-in .fbx-row.fbx-cur > div span { background: var(--t-incur); color: var(--t-curtext); }
#fbx.fbx-insel .fbx-in .fbx-row.fbx-tick > div, #fbx.fbx-insel .fbx-in .fbx-row.fbx-tick > div span { color: var(--t-inmark); }
#fbx.fbx-shift .fbx-row.fbx-file:hover .fbx-n span, #fbx.fbx-shift .fbx-row.fbx-dir:hover .fbx-n span { color: #0067a6; text-decoration: underline; cursor: pointer; }
#fbx.fbx-shift .fbx-row:hover { cursor: pointer; }
#fbx .fbx-oneclick .fbx-row.fbx-dir .fbx-n span { color: #0067a6; cursor: pointer; }
#fbx .fbx-oneclick .fbx-row.fbx-dir .fbx-n span:hover { text-decoration: underline; }
#fbx .fbx-empty { padding: 20px; color: #5f6b73; text-align: center; }
#fbx .fbx-status { display: flex; flex-wrap: wrap; gap: 4px 14px; justify-content: space-between; padding: 5px 10px; border-top: 1px solid #dde3e7; background: #f7f9fa; color: #3d474d; font-size: 12px; }
#fbx .fbx-job { display: flex; align-items: center; gap: 8px; min-width: 0; }
#fbx .fbx-bar { width: 140px; height: 8px; background: #dde3e7; border-radius: 4px; overflow: hidden; flex: none; }
#fbx .fbx-bar i { display: block; height: 100%; background: #0067a6; }
#fbx .fbx-keys { display: flex; flex-wrap: wrap; border: 1px solid #c9d2d8; border-radius: 3px; overflow: hidden; }
#fbx .fbx-keys button { flex: 1 1 100px; display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 36px; border: 0; border-right: 1px solid #dde3e7; background: #fff; cursor: pointer; padding: 0 6px; }
#fbx .fbx-keys button:hover:not(:disabled) { background: #f2f6f8; }
#fbx .fbx-keys button:disabled, #fbx .fbx-keys button.fbx-soft { color: #9aa5ac; cursor: default; }
#fbx .fbx-keys button.fbx-soft svg { stroke: #9aa5ac; }
#fbx.fbx-shift .fbx-keys button.fbx-soft { color: inherit; cursor: pointer; }
#fbx.fbx-shift .fbx-keys button.fbx-soft svg { stroke: #0067a6; }
#fbx .fbx-keys b { color: #0067a6; }
#fbx .fbx-keys button:disabled b, #fbx .fbx-keys button:disabled svg { color: #9aa5ac; stroke: #9aa5ac; }
#fbx .fbx-drop { position: absolute; inset: 0; z-index: 5; display: none; align-items: center; justify-content: center; background: rgba(0, 103, 166, .08); border: 2px dashed #0067a6; color: #004d7d; font-size: 16px; pointer-events: none; }
#fbx .fbx-drop.fbx-show { display: flex; }
#fbx .fbx-grip { position: absolute; right: 1px; bottom: 1px; width: 16px; height: 16px; cursor: nwse-resize; display: none; }
#fbx.fbx-floating .fbx-grip { display: block; }
#fbx .fbx-ctx { position: fixed; z-index: 100200; min-width: 230px; background: #fff; border: 1px solid #c9d2d8; border-radius: 4px; box-shadow: 0 8px 24px rgba(20, 40, 55, .22); padding: 4px 0; }
#fbx .fbx-ctx .fbx-mi { display: grid; grid-template-columns: 22px 1fr auto; align-items: center; gap: 10px; margin: 0 !important; border: 0 !important; box-shadow: none !important; background: none; padding: 6px 14px 6px 10px; cursor: pointer; outline: none; white-space: nowrap; }
#fbx .fbx-ctx .fbx-mi:focus, #fbx .fbx-ctx .fbx-mi:hover { background: #e3f1fb; }
#fbx .fbx-ctx .fbx-mi.fbx-dis { color: #9aa5ac; cursor: default; background: none; }
#fbx .fbx-ctx .fbx-mi svg { justify-self: center; }
#fbx .fbx-ctx .fbx-mi .fbx-chk { justify-self: center; color: #0067a6; font-size: 11px; }
#fbx .fbx-ctx kbd { font: inherit; font-size: 12px; color: #5f6b73; padding-left: 18px; background: none !important; border: 0 !important; box-shadow: none !important; }
#fbx .fbx-ctx .fbx-sep { height: 1px; background: #e3e8eb; margin: 4px 0; }
#fbx .fbx-row.fbx-cutrow > div { opacity: .5; }
#fbx-modal { position: fixed; inset: 0; z-index: 100100; display: none; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 13px; color: #2b3135; }
#fbx-modal.fbx-show { display: block; }
/* one layer per open window: a window opened from another one stands over it */
#fbx-modal .fbx-mlayer { position: fixed; inset: 0; display: flex; align-items: center; justify-content: center; background: rgba(20, 30, 38, .35); }
#fbx-modal .fbx-mlayer + .fbx-mlayer { background: rgba(20, 30, 38, .18); }
#fbx-modal .fbx-dh { cursor: move; user-select: none; }
#fbx-modal .fbx-dh button, #fbx-modal .fbx-dh a, #fbx-modal .fbx-dh input, #fbx-modal .fbx-dh select { cursor: pointer; }
#fbx-modal .fbx-dlg.fbx-placed { position: fixed; margin: 0; }
#fbx-modal .fbx-dlg { background: #fff; border: 1px solid #9fb0bb; border-radius: 4px; box-shadow: 0 12px 40px rgba(20, 40, 55, .3); width: min(560px, 94vw); max-height: 90vh; display: flex; flex-direction: column; }
#fbx-modal .fbx-dlg.fbx-wide { width: min(1100px, 96vw); height: 90vh; }
#fbx-modal .fbx-dlg.fbx-ved { width: min(900px, 94vw); height: min(62vh, 600px); }
#fbx-modal .fbx-dlg.fbx-rsz { resize: both; overflow: hidden; min-width: min-content; max-width: 98vw; max-height: 96vh; }
#fbx-modal .fbx-dlg.fbx-rsz .fbx-db { contain: inline-size; }
#fbx-modal .fbx-dlg.fbx-rsz .fbx-dh h2 { min-width: 100px; }
#fbx-modal .fbx-wrapl[hidden] { display: none; }
#fbx-modal .fbx-wrapl { display: inline-flex; align-items: center; gap: 5px; margin-left: 12px; font-size: 13px; white-space: nowrap; }
/* text with line numbers (view and edit) */
#fbx-modal .fbx-code { flex: 1; align-self: stretch; overflow: auto; background: #fff; display: grid; grid-template-columns: max-content max-content; align-content: start; font: 12px/1.45 Consolas, monospace; }
#fbx-modal .fbx-code.fbx-wrap { grid-template-columns: max-content minmax(0, 1fr); }
#fbx-modal .fbx-code i { font-style: normal; color: #8a959c; text-align: right; padding: 0 8px 0 10px; background: #f4f6f7; border-right: 1px solid #e3e8eb; user-select: none; position: sticky; left: 0; }
#fbx-modal .fbx-code span { white-space: pre; padding: 0 10px; }
#fbx-modal .fbx-code.fbx-wrap span { white-space: pre-wrap; word-break: break-word; }
#fbx-modal .fbx-ed { flex: 1; min-height: 0; display: flex; border: 1px solid #c9d2d8; border-radius: 3px; overflow: hidden; }
#fbx-modal .fbx-gut { flex: none; overflow: hidden; background: #f4f6f7; border-right: 1px solid #e3e8eb; color: #8a959c; text-align: right; padding: 8px 8px 60px 10px; font: 12px/1.45 Consolas, monospace; user-select: none; white-space: pre; }
#fbx-modal .fbx-gut div { overflow: hidden; }
/* the dashboard sets its own font on every div and span: the code font wins here */
#fbx-modal .fbx-code i, #fbx-modal .fbx-code span, #fbx-modal .fbx-gut, #fbx-modal .fbx-gut div, #fbx-modal .fbx-mirror, #fbx-modal .fbx-mirror div { font-family: Consolas, 'DejaVu Sans Mono', monospace !important; font-size: 12px !important; line-height: 1.45 !important; }
#fbx-modal .fbx-wrapl, #fbx-modal .fbx-dh .fbx-switch { align-self: center; }
#fbx-modal .fbx-mirror { position: absolute; visibility: hidden; left: -9999px; top: 0; font: 12px/1.45 Consolas, monospace; white-space: pre-wrap; word-break: break-word; tab-size: 4; }
#fbx-modal .fbx-dlg.fbx-mid { width: min(760px, 96vw); }
#fbx-modal .fbx-dlg.fbx-find { width: min(1100px, 96vw); max-height: 94vh; }
#fbx-modal .fbx-dh { display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-bottom: 1px solid #dde3e7; }
#fbx-modal .fbx-dh h2 { margin: 0; font-size: 17px; font-weight: 400; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-db { padding: 14px 16px; overflow: auto; flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 10px; }
#fbx-modal .fbx-df { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 16px; border-top: 1px solid #dde3e7; flex-wrap: wrap; }
#fbx-modal .fbx-btn { height: 32px; padding: 0 16px; border: 1px solid #c9d2d8; border-radius: 3px; background: #fff; cursor: pointer; }
#fbx-modal .fbx-btn.fbx-pri { background: #0067a6; border-color: #0067a6; color: #fff; }
#fbx-modal .fbx-btn.fbx-danger { background: #b3261e; border-color: #b3261e; color: #fff; }
#fbx-modal .fbx-btn.fbx-left { margin-right: auto; border: 0; color: #0067a6; padding: 0 4px; }
#fbx-modal input[type=text], #fbx-modal input[type=password], #fbx-modal select { height: 30px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 8px; }
#fbx-modal .fbx-field { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 8px 10px; align-items: center; }
#fbx-modal .fbx-field input, #fbx-modal .fbx-field select { min-width: 0; max-width: 100%; }
#fbx-modal .fbx-row2 { display: flex; gap: 6px; min-width: 0; }
#fbx-modal .fbx-row2 > input { flex: 1 1 0; min-width: 0; }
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
#fbx-modal .fbx-view > iframe, #fbx-modal .fbx-view div > iframe { flex: 1; }
/* View › Markdown: as GitHub shows it */
#fbx-modal .fbx-md { flex: 1; align-self: stretch; overflow: auto; background: #fff; padding: 18px 32px 28px; font: 14px/1.6 -apple-system, 'Segoe UI', Helvetica, Arial, sans-serif; color: #1f2328; word-wrap: break-word; }
#fbx-modal .fbx-md > :first-child { margin-top: 0; }
#fbx-modal .fbx-md h1, #fbx-modal .fbx-md h2, #fbx-modal .fbx-md h3, #fbx-modal .fbx-md h4, #fbx-modal .fbx-md h5, #fbx-modal .fbx-md h6 { margin: 24px 0 12px; font-weight: 600; line-height: 1.25; }
#fbx-modal .fbx-md h1 { font-size: 2em; padding-bottom: .3em; border-bottom: 1px solid #d1d9e0; }
#fbx-modal .fbx-md h2 { font-size: 1.5em; padding-bottom: .3em; border-bottom: 1px solid #d1d9e0; }
#fbx-modal .fbx-md h3 { font-size: 1.25em; }
#fbx-modal .fbx-md h4 { font-size: 1em; }
#fbx-modal .fbx-md h5 { font-size: .875em; }
#fbx-modal .fbx-md h6 { font-size: .85em; color: #59636e; }
#fbx-modal .fbx-md p, #fbx-modal .fbx-md ul, #fbx-modal .fbx-md ol, #fbx-modal .fbx-md blockquote, #fbx-modal .fbx-md table, #fbx-modal .fbx-md pre, #fbx-modal .fbx-md details, #fbx-modal .fbx-md dl { margin: 0 0 16px; }
#fbx-modal .fbx-md ul, #fbx-modal .fbx-md ol { padding-left: 2em; }
#fbx-modal .fbx-md li + li { margin-top: .25em; }
#fbx-modal .fbx-md li > ul, #fbx-modal .fbx-md li > ol { margin: .25em 0 0; }
#fbx-modal .fbx-md li.fbx-md-task { list-style: none; margin-left: -1.4em; }
#fbx-modal .fbx-md li.fbx-md-task input { margin: 0 .3em 0 0; vertical-align: middle; }
#fbx-modal .fbx-md a { color: #0969da; text-decoration: none; cursor: pointer; }
#fbx-modal .fbx-md a:hover { text-decoration: underline; }
#fbx-modal .fbx-md a:not([href]) { color: inherit; cursor: text; text-decoration: none; }
#fbx-modal .fbx-md code { font: 85%/1.45 Consolas, 'DejaVu Sans Mono', monospace; background: rgba(129, 139, 152, .12); padding: .2em .4em; border-radius: 6px; }
#fbx-modal .fbx-md pre { position: relative; background: #f6f8fa; border-radius: 6px; padding: 14px 16px; overflow: auto; white-space: pre; word-break: normal; flex: none; }
#fbx-modal .fbx-md pre code { background: none; padding: 0; font-size: 12.5px; border-radius: 0; }
#fbx-modal .fbx-md .fbx-md-lang { position: absolute; top: 4px; right: 8px; font: 11px sans-serif; color: #8a959c; }
#fbx-modal .fbx-md pre.fbx-md-front { border-left: 3px solid #c9d2d8; }
#fbx-modal .fbx-md blockquote { padding: 0 1em; color: #59636e; border-left: .25em solid #d1d9e0; }
#fbx-modal .fbx-md blockquote.fbx-md-note { border-color: #0969da; } #fbx-modal .fbx-md blockquote.fbx-md-note > p:first-child strong { color: #0969da; }
#fbx-modal .fbx-md blockquote.fbx-md-tip { border-color: #1a7f37; } #fbx-modal .fbx-md blockquote.fbx-md-tip > p:first-child strong { color: #1a7f37; }
#fbx-modal .fbx-md blockquote.fbx-md-important { border-color: #8250df; } #fbx-modal .fbx-md blockquote.fbx-md-important > p:first-child strong { color: #8250df; }
#fbx-modal .fbx-md blockquote.fbx-md-warning { border-color: #9a6700; } #fbx-modal .fbx-md blockquote.fbx-md-warning > p:first-child strong { color: #9a6700; }
#fbx-modal .fbx-md blockquote.fbx-md-caution { border-color: #d1242f; } #fbx-modal .fbx-md blockquote.fbx-md-caution > p:first-child strong { color: #d1242f; }
#fbx-modal .fbx-md table { border-collapse: collapse; display: block; width: max-content; max-width: 100%; overflow: auto; }
#fbx-modal .fbx-md th, #fbx-modal .fbx-md td { border: 1px solid #d1d9e0; padding: 6px 13px; }
#fbx-modal .fbx-md th { font-weight: 600; }
#fbx-modal .fbx-md tr:nth-child(2n) td { background: #f6f8fa; }
#fbx-modal .fbx-md img { max-width: 100%; max-height: none; }
#fbx-modal .fbx-md hr { height: .25em; padding: 0; margin: 24px 0; background: #d1d9e0; border: 0; }
#fbx-modal .fbx-md kbd { font: 11px Consolas, monospace; padding: 3px 5px; border: 1px solid #d1d9e0; border-bottom-color: #b6c0c8; border-radius: 6px; background: #f6f8fa; }
#fbx-modal .fbx-md summary { cursor: pointer; }
/* View › Table (CSV, TSV) */
#fbx-modal .fbx-csv { flex: 1; align-self: stretch; overflow: auto; background: #fff; }
#fbx-modal .fbx-csv table { border-collapse: collapse; font-size: 12.5px; }
#fbx-modal .fbx-csv th, #fbx-modal .fbx-csv td { border: 1px solid #e3e8eb; padding: 3px 8px; white-space: nowrap; max-width: 420px; overflow: hidden; text-overflow: ellipsis; }
#fbx-modal .fbx-csv thead th { position: sticky; top: 0; background: #eef2f4; z-index: 1; }
#fbx-modal .fbx-csv td.fbx-r, #fbx-modal .fbx-csv th.fbx-r { color: #8a959c; text-align: right; background: #f4f6f7; }
#fbx-modal textarea.fbx-edit { flex: 1; min-width: 0; min-height: 0; resize: none; border: 0; outline: none; padding: 8px; font: 12px/1.45 Consolas, 'DejaVu Sans Mono', monospace; tab-size: 4; }
#fbx-modal textarea.fbx-edit[wrap=off] { white-space: pre; overflow: auto; }
#fbx-modal ul { margin: 0; padding-left: 20px; max-height: 200px; overflow: auto; }
#fbx-modal .fbx-info { display: grid; grid-template-columns: 130px 1fr; gap: 6px 12px; align-items: baseline; }
#fbx-modal .fbx-info > span { color: #5f6b73; }
#fbx-modal .fbx-info > div { overflow-wrap: anywhere; }
#fbx-modal .fbx-mono { font-family: Consolas, monospace; font-size: 12px; }
#fbx-modal table.fbx-rwx { border-collapse: collapse; }
#fbx-modal table.fbx-rwx th, #fbx-modal table.fbx-rwx td { padding: 3px 10px; text-align: center; font-weight: 400; }
#fbx-modal table.fbx-rwx th:first-child, #fbx-modal table.fbx-rwx td:first-child { text-align: left; color: #5f6b73; padding-left: 0; }
/* Read, Write and Execute: the same width each, so the boxes are evenly spaced */
#fbx-modal table.fbx-rwx th:nth-last-child(-n+3), #fbx-modal table.fbx-rwx td:nth-last-child(-n+3),
#fbx-modal #ff-rwx th:nth-last-child(-n+3), #fbx-modal #ff-rwx td:nth-last-child(-n+3) { width: 4.6em; min-width: 4.6em; padding-left: 0; padding-right: 0; text-align: center; white-space: nowrap; }
#fbx-modal input.fbx-oct { width: 70px; font-family: Consolas, monospace; }
#fbx-modal .fbx-switch { display: inline-flex; border: 1px solid #c9d2d8; border-radius: 3px; overflow: hidden; vertical-align: middle; }
#fbx-modal .fbx-switch button { border: 0; background: #fff; padding: 3px 12px; cursor: pointer; }
#fbx-modal .fbx-switch button[aria-pressed="true"] { background: #0067a6; color: #fff; }
#fbx-modal .fbx-sec { color: #5f6b73; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; margin-top: 4px; }
#fbx-modal .fbx-bar { display: block; background: #dde3e7; overflow: hidden; }
#fbx-modal .fbx-bar i { display: block; height: 100%; background: #0067a6; transition: width .3s; }
#fbx-modal .fbx-ftabs { display: flex; gap: 2px; border-bottom: 1px solid #c9d2d8; }
#fbx-modal .fbx-ftabs button { border: 1px solid #dde3e7; border-bottom: 0; border-radius: 4px 4px 0 0; background: #eef2f4; padding: 5px 14px; cursor: pointer; }
#fbx-modal .fbx-ftabs button[aria-pressed="true"] { background: #fff; border-color: #c9d2d8; font-weight: 600; margin-bottom: -1px; }
#fbx-modal .fbx-fpages { display: grid; min-height: 0; }
#fbx-modal .fbx-fpage { grid-area: 1 / 1; display: flex; flex-direction: column; gap: 8px; min-width: 0; }
#fbx-modal .fbx-fpage.fbx-off { visibility: hidden; }
#fbx-modal .fbx-fpage.fbx-resp { height: 0; min-height: 100%; }
/* Find: Conditions in two columns of frames */
#fbx-modal .fbx-fcols { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 0 16px; align-items: stretch; }
#fbx-modal .fbx-fcol { display: flex; flex-direction: column; min-width: 0; }
#fbx-modal .fbx-chk2 { display: grid; grid-template-columns: var(--c2w, max-content) max-content; gap: 4px 20px; }
#fbx-modal .fbx-chk2 > label { white-space: nowrap; }
#fbx-modal .fbx-tf > .fbx-swcell { grid-row: 1 / 3; align-self: center; }
#fbx-modal .fbx-tf > .fbx-chk2 { grid-column: 2; }
#fbx-modal .fbx-offd .fbx-chk2 label { color: #9aa5ac; }
#fbx-modal .fbx-box .fbx-field { grid-template-columns: max-content minmax(0, 1fr); }
#fbx-modal .fbx-fcols .fbx-field { grid-template-columns: 140px minmax(0, 1fr); }
#fbx-modal .fbx-fcols .fbx-field > input, #fbx-modal .fbx-fcols .fbx-field > select { width: 100%; justify-self: stretch; }
#fbx-modal .fbx-fcols .fbx-field > span > label { white-space: nowrap; }
#fbx-modal .fbx-pair { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 6px; }
#fbx-modal .fbx-pair3 { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) auto; gap: 6px; align-items: center; }
#fbx-modal .fbx-pair input, #fbx-modal .fbx-pair select, #fbx-modal .fbx-pair3 input, #fbx-modal .fbx-pair3 select { width: 100%; min-width: 0; }
/* Find › Properties › Rights: "Rights" in the label column, on the line of Read / Write / Execute; the boxes under the fields */
#fbx-modal .fbx-rrow { grid-column: 1 / -1; }
#fbx-modal #ff-rwx { width: 100%; }
#fbx-modal #ff-rwx th, #fbx-modal #ff-rwx td { padding: 3px 0 3px 18px; }
#fbx-modal #ff-rwx th:first-child, #fbx-modal #ff-rwx td:first-child { width: 150px; padding: 3px 0; }
#fbx-modal #ff-rwx td:nth-child(2) { padding-left: 0; text-align: left; color: #5f6b73; }
#fbx-modal #ff-rwx + .fbx-hint { padding-left: 150px; }
/* the Properties frame as tall as the three frames beside it */
#fbx-modal .fbx-fcol > .fbx-box:only-child { flex: 1; }
/* a tick box with its text is clickable only as wide as it is, not across the window */
#fbx-modal label:has(> input[type=checkbox]), #fbx-modal label:has(> input[type=radio]) { width: fit-content; max-width: 100%; align-self: flex-start; justify-self: start; }
#fbx-modal [hidden] { display: none !important; }
/* Download manager › Local AI models */
#fbx-modal .fbx-dd { position: relative; display: inline-flex; }
#fbx-modal .fbx-dd[hidden] { display: none; }
#fbx-modal .fbx-ddb { height: 30px; min-width: 9em; border: 1px solid #c9d2d8; border-radius: 3px; background: #fff; padding: 0 24px 0 8px; text-align: left; cursor: pointer; position: relative; white-space: nowrap; }
#fbx-modal .fbx-ddb::after { content: '\25be'; position: absolute; right: 8px; top: 50%; transform: translateY(-50%); color: #5f6b73; }
#fbx-modal .fbx-ddb:focus { outline: none; border-color: #7fb3d5; }
#fbx-modal .fbx-ddl { position: absolute; top: calc(100% + 2px); left: 0; z-index: 20; min-width: 100%; background: #fff; border: 1px solid #9fb0bb; border-radius: 3px; box-shadow: 0 6px 18px rgba(20, 40, 55, .25); padding: 3px 0; }
#fbx-modal .fbx-ddl [data-fv] { padding: 4px 10px; cursor: default; white-space: nowrap; }
#fbx-modal .fbx-ddl [data-fv].fbx-cur { background: #0067a6; color: #fff; }
#fbx-modal .fbx-fmtnote { display: flex; gap: 7px; align-items: flex-start; background: #f2f7fb; border: 1px solid #d6e6f2; border-radius: 3px; padding: 5px 8px; font-size: 12px; color: #3d474d; line-height: 1.35; }
#fbx-modal .fbx-fmtnote svg { flex: none; margin-top: 1px; }
#fbx-modal .fbx-fmtnote[hidden] { display: none; }
#fbx-modal .fbx-radios { display: flex; gap: 22px; align-items: center; }
#fbx-modal .fbx-radios label { display: inline-flex; gap: 6px; align-items: center; }
#fbx-modal .fbx-aifiles { display: flex; flex-direction: column; gap: 6px; margin-top: 6px; }
#fbx-modal .fbx-alist { height: 260px; }
#fbx-modal .fbx-arow { display: grid; grid-template-columns: 34px minmax(0, 1fr) 110px; align-items: center; min-height: 26px; padding-right: 8px; border-bottom: 1px solid #eef1f3; cursor: default; }
#fbx-modal .fbx-arow > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-arow .fbx-tk { display: flex; justify-content: center; }
#fbx-modal .fbx-arow .fbx-r { text-align: right; justify-self: end; }
#fbx-modal .fbx-arow.fbx-tick { background: #e3f1fb; }
#fbx-modal .fbx-arow.fbx-cur { box-shadow: inset 0 1px 0 #0067a6, inset 0 -1px 0 #0067a6; }
#fbx-modal .fbx-ahead { position: sticky; top: 0; z-index: 1; background: #eef2f4; border-bottom: 1px solid #c9d2d8; font-weight: 600; }
#fbx-modal .fbx-ahead button { border: 0; background: none; height: 26px; padding: 0 8px; font: inherit; font-weight: 600; text-align: left; cursor: pointer; }
#fbx-modal .fbx-ahead button.fbx-tk { justify-content: center; padding: 0; }
#fbx-modal .fbx-lnk { border: 0; background: none; padding: 0 2px; color: #0067a6; text-decoration: underline; cursor: pointer; font: inherit; }
/* download lists */
#fbx-modal .fbx-dtool { display: flex; gap: 6px; flex-wrap: wrap; }
#fbx-modal .fbx-dlists { height: 200px; flex: 0 0 auto; }
#fbx-modal .fbx-ditems { height: 220px; flex: 1 0 auto; }
#fbx-modal .fbx-drow, #fbx-modal .fbx-irow, #fbx-modal .fbx-erow { display: grid; align-items: center; min-height: 26px; padding-right: 8px; border-bottom: 1px solid #eef1f3; cursor: default; column-gap: 6px; }
#fbx-modal .fbx-drow { grid-template-columns: 34px minmax(160px, 1fr) 190px 170px 56px; }
#fbx-modal .fbx-irow { grid-template-columns: 40px minmax(160px, 1fr) minmax(120px, 220px) 80px minmax(140px, 260px); padding-left: 4px; }
#fbx-modal .fbx-erow { grid-template-columns: 34px 40px minmax(160px, 1fr) minmax(140px, 260px) 150px; }
#fbx-modal .fbx-drow > span, #fbx-modal .fbx-irow > span, #fbx-modal .fbx-erow > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-drow .fbx-tk, #fbx-modal .fbx-erow .fbx-tk { display: flex; justify-content: center; }
#fbx-modal .fbx-drow .fbx-r, #fbx-modal .fbx-irow .fbx-r, #fbx-modal .fbx-erow .fbx-r { text-align: right; justify-self: end; }
#fbx-modal .fbx-drow.fbx-tick, #fbx-modal .fbx-erow.fbx-tick { background: #e3f1fb; }
#fbx-modal .fbx-drow.fbx-cur, #fbx-modal .fbx-erow.fbx-cur { box-shadow: inset 0 1px 0 #0067a6, inset 0 -1px 0 #0067a6; }
#fbx-modal .fbx-drow input[type=text], #fbx-modal .fbx-drow input[type=datetime-local] { width: 100%; height: 22px; box-sizing: border-box; border: 1px solid #7fb3d5; border-radius: 2px; padding: 0 4px; font: inherit; }
#fbx-modal .fbx-pill { font-size: 11px; padding: 1px 7px; border-radius: 9px; white-space: nowrap; }
#fbx-modal .fbx-p-wait { background: #eef2f4; color: #5f6b73; }
#fbx-modal .fbx-p-sch { background: #e3f1fb; color: #0067a6; }
#fbx-modal .fbx-p-run, #fbx-modal .fbx-p-ok { background: #e2f4e6; color: #1d6b33; }
#fbx-modal .fbx-p-pause { background: #fdf1dc; color: #8a5a00; }
#fbx-modal .fbx-p-err { background: #fbe4e2; color: #b3261e; }
#fbx-modal .fbx-days { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 4px; }
#fbx-modal .fbx-days label { display: inline-flex; gap: 4px; align-items: center; white-space: nowrap; }
#fbx-modal .fbx-mdays label { min-width: 42px; }
#fbx-modal .fbx-dadv { display: flex; flex-direction: column; gap: 8px; }
#fbx-modal .fbx-dadv select, #fbx-modal .fbx-dsched select { height: 26px; }
#fbx-modal [data-sf][hidden] { display: none !important; }
#fbx-modal .fbx-cl { margin: 2px 0; }
#fbx-modal .fbx-cl-good { color: #1d6b33; }
#fbx-modal .fbx-cl-warn { color: #8a5a00; }
#fbx-modal .fbx-cl-bad { color: #b3261e; }
/* the folder chooser */
#fbx-modal .fbx-fpath { padding: 4px 2px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-flist { height: 300px; overflow-y: scroll; border: 1px solid #dde3e7; border-radius: 3px; outline: none; }
#fbx-modal .fbx-frow, #fbx-modal .fbx-prow { display: grid; align-items: center; min-height: 26px; padding: 0 8px 0 4px; border-bottom: 1px solid #eef1f3; cursor: default; column-gap: 6px; }
#fbx-modal .fbx-frow { grid-template-columns: 34px minmax(160px, 1fr) 90px 100px 130px; }
#fbx-modal .fbx-noTick .fbx-frow { grid-template-columns: minmax(160px, 1fr) 90px 100px 130px; }
#fbx-modal .fbx-prow { grid-template-columns: minmax(160px, 1fr) 90px 100px 150px 130px; }
#fbx-modal .fbx-frow > span, #fbx-modal .fbx-prow > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-frow .fbx-tk { display: flex; justify-content: center; }
#fbx-modal .fbx-frow .fbx-r, #fbx-modal .fbx-prow .fbx-r { text-align: right; justify-self: end; }
#fbx-modal .fbx-frow.fbx-tick { background: #e3f1fb; }
#fbx-modal .fbx-frow.fbx-cur, #fbx-modal .fbx-prow.fbx-cur, #fbx-modal .fbx-irow.fbx-cur { box-shadow: inset 0 1px 0 #0067a6, inset 0 -1px 0 #0067a6; }
#fbx-modal #di-body { display: flex; flex-direction: column; gap: 14px; flex: 1 0 auto; min-height: 0; }
#fbx-modal #di-body > .fbx-field { margin: 0; }
#fbx-modal .fbx-difiles { height: 220px; flex: 1 0 auto; }
#fbx-modal .fbx-dpfiles { height: 320px; margin-top: 8px; flex: 1 0 auto; }
#fbx-modal .fbx-fbar { display: flex; align-items: center; gap: 6px; }
#fbx-modal .fbx-fbar .fbx-bar { flex: 1; width: auto; height: 8px; border-radius: 4px; }
#fbx-modal .fbx-fbar > span:last-child { width: 34px; text-align: right; font-size: 12px; color: #5f6b73; }
#fbx-modal .fbx-log { flex: 1 0 auto; height: 380px; overflow: auto; margin: 0 0 6px; padding: 8px 10px; background: #f7f9fa; border: 1px solid #dde3e7; border-radius: 3px; font: 12px/1.45 Consolas, Menlo, monospace; white-space: pre-wrap; word-break: break-word; outline: none; }
#fbx-modal .fbx-ronote { background: #fff6e0; border: 1px solid #f0d58c; border-radius: 3px; padding: 6px 10px; margin-bottom: 8px; }
#fbx-modal .fbx-dphead { min-height: 44px; }
#fbx-modal .fbx-flist:focus { border-color: #7fb3d5; }
#fbx-modal .fbx-flist .fbx-th { position: sticky; top: 0; background: #eef2f4; border-bottom: 1px solid #c9d2d8; }
#fbx-modal .fbx-flist .fbx-th button { width: 100%; height: 26px; border: 0; background: none; text-align: left; font-weight: 600; padding: 0 8px; cursor: pointer; }
#fbx-modal .fbx-fpr { display: flex; align-items: center; gap: 6px; padding: 3px 8px; cursor: default; white-space: nowrap; }
#fbx-modal .fbx-fpr:hover { background: #f2f7fb; }
#fbx-modal .fbx-fpr.fbx-cur { background: #0067a6; color: #fff; }
#fbx-modal .fbx-fres { flex: 1; min-height: 220px; overflow: auto; border: 1px solid #dde3e7; border-radius: 3px; outline: none; }
#fbx-modal .fbx-fres:focus { border-color: #7fb3d5; }
#fbx-modal .fbx-fgrid { display: grid; grid-template-columns: 34px minmax(140px, 1.2fr) minmax(140px, 1.5fr) max-content max-content; }
#fbx-modal .fbx-fgrid .fbx-th { position: sticky; top: 0; background: #eef2f4; border-bottom: 1px solid #c9d2d8; }
#fbx-modal .fbx-fgrid .fbx-th button { width: 100%; height: 28px; border: 0; background: none; text-align: left; font-weight: 600; padding: 0 8px; cursor: pointer; }
#fbx-modal .fbx-fgrid .fbx-th button.fbx-r { text-align: right; }
#fbx-modal .fbx-frow > div { display: flex; align-items: center; gap: 6px; padding: 0 8px; height: 26px; border-bottom: 1px solid #eef1f3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: default; }
#fbx-modal .fbx-frow > div.fbx-r { justify-content: flex-end; }
#fbx-modal .fbx-frow > div.fbx-c { justify-content: center; padding: 0; }
#fbx-modal .fbx-frow .fbx-n span { overflow: hidden; text-overflow: ellipsis; }
#fbx-modal .fbx-frow.fbx-tick > div { background: #e3f1fb; }
#fbx-modal .fbx-frow.fbx-cur > div { box-shadow: inset 0 1px 0 #0067a6, inset 0 -1px 0 #0067a6; }
#fbx-modal .fbx-empty { padding: 20px; color: #5f6b73; text-align: center; }
#fbx-modal .fbx-field input[type=text], #fbx-modal .fbx-field input[type=number], #fbx-modal .fbx-field input[type=datetime-local] { height: 30px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 8px; min-width: 0; }
#fbx-modal .fbx-field > input[type=text] { width: 100%; }
#fbx-modal.fbx-shift .fbx-frow:hover .fbx-n span { color: #0067a6; text-decoration: underline; cursor: pointer; }
#fbx-modal .fbx-spages { flex: none; }
/* frames (div, not fieldset: the dashboard styles fieldsets) */
#fbx-modal .fbx-box { position: relative; min-width: 0; border: 1px solid #d3dbe0; border-radius: 4px; padding: 16px 12px 10px; margin-top: 9px; display: flex; flex-direction: column; gap: 6px; }
#fbx-modal .fbx-boxt { position: absolute; top: -8px; left: 8px; padding: 0 5px; background: #fff; color: #5f6b73; font-size: 11px; line-height: 15px; text-transform: uppercase; letter-spacing: .05em; white-space: nowrap; }
#fbx-modal .fbx-boxr { position: absolute; top: -13px; right: 8px; padding: 0 4px; background: #fff; }
#fbx-modal .fbx-boxr .fbx-switch button { padding: 1px 10px; }
#fbx-modal .fbx-box > .fbx-field { margin: 0; }
#fbx-modal .fbx-box > .fbx-btn { align-self: stretch; }
/* Panel settings: the window takes the size of the page shown, and keeps its top where it is (as on a Mac) */
#fbx-modal .fbx-dlg.fbx-set { width: fit-content; min-width: min(540px, 96vw); max-width: min(1100px, 96vw); max-height: 94vh; }
#fbx-modal .fbx-dlg.fbx-set.fbx-anim { overflow: hidden; transition: width .2s ease, height .2s ease; }
#fbx-modal .fbx-spages > .fbx-fpage.fbx-off { display: none; }
#fbx-modal .fbx-spages.fbx-meas > .fbx-fpage.fbx-off { display: flex; visibility: hidden; position: absolute; }
#fbx-modal .fbx-spages .fbx-hint { max-width: 560px; }
#fbx-modal #fbx-s-warns { align-self: flex-start; width: max-content; max-width: 100%; }
#fbx-modal .fbx-wrow { display: flex; align-items: center; justify-content: space-between; gap: 40px; }
#fbx-modal .fbx-wrow > span:first-child { min-width: 0; }
#fbx-modal .fbx-switch { flex: none; }
#fbx-modal .fbx-switch button { white-space: nowrap; }
#fbx-modal .fbx-wall { border-top: 1px solid #e3e8eb; padding-top: 8px; margin-top: 2px; }
#fbx-modal .fbx-alloff .fbx-wrow:not(.fbx-wall) { opacity: .45; pointer-events: none; }
#fbx-modal .fbx-scols { display: grid; grid-template-columns: max-content minmax(max-content, 1fr); gap: 0 16px; align-items: stretch; }
/* Style: the frames on the left; Preview level with Colours down to Cursor and marks, Presets level with Current path */
#fbx-modal .fbx-slay { display: grid; grid-template-columns: max-content 250px; gap: 0 16px; align-items: start; justify-content: start; }
#fbx-modal .fbx-slay > .fbx-box { grid-column: 1; }
#fbx-modal .fbx-slay > #fbx-s-pvbox { grid-column: 2; grid-row: 1 / 3; align-self: stretch; }
#fbx-modal .fbx-slay > #fbx-s-psbox { grid-column: 2; grid-row: 3 / 5; }
#fbx-modal #fbx-s-psbox .fbx-btn { height: 26px; padding: 0 10px; }
#fbx-modal #fbx-s-pvbox .fbx-tpv { position: absolute; inset: 16px 12px 10px; grid-template-rows: 1fr 1fr; }
/* file type colours: the ON / OFF switch standing on the left, in the label column, so the drop-downs line up with the other frames */
#fbx-modal .fbx-tg { position: relative; }
#fbx-modal .fbx-tg > .fbx-switch { position: absolute; left: 0; top: 50%; transform: translateY(-50%); }
#fbx-modal .fbx-tg > .fbx-cl1 { padding-left: 62px; }
#fbx-modal .fbx-switch.fbx-vert { flex-direction: column; }
#fbx-modal .fbx-switch.fbx-vert button { padding: 4px 12px; }
#fbx-modal .fbx-switch.fbx-vert button + button { border-top: 1px solid #c9d2d8; }
#fbx-modal .fbx-tpv { grid-template-columns: 1fr; }
/* colour rows: label, drop-down, label, drop-down - the same on every row, every frame */
#fbx-modal .fbx-cg4 { display: grid; grid-template-columns: var(--clw, 150px) max-content var(--clw, 150px) max-content; gap: 6px 14px; align-items: center; justify-content: start; }
#fbx-modal .fbx-cg2 { display: grid; grid-template-columns: calc(var(--clw, 150px) + var(--cpw, 168px) + 14px) max-content; gap: 4px 14px; }
#fbx-modal .fbx-cl { min-width: 0; white-space: nowrap; }
#fbx-modal .fbx-crow2 { display: flex; align-items: center; gap: 14px; }
#fbx-modal .fbx-crow2 input[type=range] { width: 160px; flex: none; }
#fbx-modal .fbx-cpick { flex: none; width: var(--cpw, 168px); height: 26px; display: flex; align-items: center; gap: 7px; padding: 0 6px; border: 1px solid #c9d2d8; border-radius: 3px; background: #fff; cursor: pointer; font: inherit; color: #2b3135; text-align: left; }
#fbx-modal .fbx-cpick:focus { outline: 2px solid #7fb3d5; outline-offset: -1px; }
#fbx-modal .fbx-cpick span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#fbx-modal .fbx-cpick b { font-weight: 400; color: #5f6b73; }
#fbx-modal .fbx-cpick i, #fbx-modal .fbx-ci i { flex: none; width: 16px; height: 14px; border: 1px solid #6b7a84; }
#fbx-modal .fbx-clist { position: fixed; z-index: 3; max-height: 194px; overflow-y: scroll; background: #fff; border: 1px solid #7fb3d5; box-shadow: 0 6px 18px rgba(20, 40, 55, .25); }
#fbx-modal .fbx-clist[hidden] { display: none; }
#fbx-modal .fbx-ci { display: flex; align-items: center; gap: 8px; height: 24px; padding: 0 8px; cursor: pointer; white-space: nowrap; }
#fbx-modal .fbx-ci:hover { background: #eef5fa; }
#fbx-modal .fbx-ci.fbx-on { background: #0067a6; color: #fff; }
#fbx-modal #fbx-s-cust { position: fixed; left: 50%; top: 40%; width: 1px; height: 1px; opacity: 0; border: 0; padding: 0; pointer-events: none; }
#fbx-modal .fbx-dim { color: #9aa5ac; }
#fbx-modal .fbx-tpv { display: grid; gap: 8px; }
#fbx-modal .fbx-tpvp { border: 1px solid #c9d2d8; border-radius: 3px; overflow: hidden; min-height: 0; }
#fbx-modal .fbx-tpvh { padding: 3px 8px; font-size: 12px; }
#fbx-modal .fbx-tpvr { display: flex; align-items: center; gap: 6px; padding: 2px 8px; white-space: nowrap; overflow: hidden; }
#fbx-modal .fbx-tpvr svg { flex: none; }
#fbx-modal .fbx-preview { border: 1px solid #dde3e7; border-radius: 3px; padding: 6px 10px; white-space: nowrap; overflow: hidden; }
#fbx-signin { max-width: 380px; margin: 12vh auto; padding: 28px; border: 1px solid #dde3e7; border-radius: 4px; display: none; flex-direction: column; gap: 12px; }
#fbx-signin.fbx-show { display: flex; }
#fbx-signin h1 { margin: 0; font-size: 22px; font-weight: 400; }
#fbx-signin label { display: flex; flex-direction: column; gap: 4px; color: #5f6b73; }
#fbx-signin input { height: 34px; border: 1px solid #c9d2d8; border-radius: 3px; padding: 0 10px; color: #2b3135; }
#fbx-signin button { height: 36px; border: 0; border-radius: 3px; background: #0067a6; color: #fff; cursor: pointer; }
#fbx-signin .fbx-err { color: #b3261e; min-height: 18px; }
@media (max-width: 760px) { #fbx .fbx-locs { display: none; } }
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
        <nav class="fbx-locs" aria-label="Locations"><h3 id="fbx-locs-h">Locations</h3><div id="fbx-locs"></div><div id="fbx-favs"></div></nav>
        <div class="fbx-main">
            <div class="fbx-gbar">
                <button type="button" class="fbx-tbtn" id="fbx-find" title="Find files (Alt+F7)"></button>
                <button type="button" class="fbx-tbtn" id="fbx-wgetb"></button>
                <span style="flex:1"></span>
                <div class="fbx-seg" role="group" aria-label="Panels" id="fbx-pmode"><button type="button" data-pm="single" aria-pressed="true">Single</button><button type="button" data-pm="dual" aria-pressed="false">Dual</button></div>
                <button type="button" class="fbx-tbtn" id="fbx-hidden" aria-pressed="false">Hidden files</button>
                <button type="button" class="fbx-ib" id="fbx-refresh" aria-label="Refresh (Ctrl+R)"></button>
                <button type="button" class="fbx-ib" id="fbx-settings" aria-label="Panel settings"></button>
            </div>
            <div class="fbx-panes" id="fbx-panes">
<?php foreach (array('' => 0, '-r' => 1) as $sfx => $pi): ?>
                <section class="fbx-panel" id="fbx-panel<?php echo $sfx; ?>" data-pi="<?php echo $pi; ?>" tabindex="0" aria-label="<?php echo $pi ? 'Right panel' : 'Files'; ?>"<?php echo $pi ? ' hidden' : ''; ?>>
                    <div class="fbx-tools">
                        <button type="button" class="fbx-ib" id="fbx-back<?php echo $sfx; ?>" aria-label="Back (Alt+Left)"></button>
                        <button type="button" class="fbx-ib" id="fbx-fwd<?php echo $sfx; ?>" aria-label="Forward (Alt+Right)"></button>
                        <button type="button" class="fbx-ib" id="fbx-up<?php echo $sfx; ?>" aria-label="Up one folder (Backspace)"></button>
                        <div class="fbx-path" id="fbx-path<?php echo $sfx; ?>"></div>
                    </div>
                    <div class="fbx-tabs" id="fbx-tabs<?php echo $sfx; ?>" role="tablist" title="Double-click an empty place for a new tab; right-click for the tab menu"></div>
                    <div class="fbx-note" id="fbx-note<?php echo $sfx; ?>" hidden></div>
                    <div class="fbx-list" id="fbx-list<?php echo $sfx; ?>"><div class="fbx-grid" id="fbx-grid<?php echo $sfx; ?>"></div></div>
                    <div class="fbx-qf" id="fbx-qf<?php echo $sfx; ?>" hidden><label for="fbx-qfi<?php echo $sfx; ?>">Filter</label><input type="text" id="fbx-qfi<?php echo $sfx; ?>" spellcheck="false" autocomplete="off" placeholder="type to filter, * and ? work"></div>
                    <div class="fbx-status"><span id="fbx-sel<?php echo $sfx; ?>"></span><span id="fbx-free<?php echo $sfx; ?>"></span></div>
                    <div class="fbx-drop" id="fbx-drop<?php echo $sfx; ?>">Drop files here to upload them to this folder</div>
                </section>
<?php endforeach; ?>
            </div>
            <div class="fbx-jobline" id="fbx-job"></div>
            <div class="fbx-keys" id="fbx-keys"></div>
        </div>
    </div>
    <div class="fbx-toast" id="fbx-toast" hidden></div>
    <svg class="fbx-grip" id="fbx-grip" viewBox="0 0 16 16" aria-hidden="true"><path d="M15 6L6 15M15 10L10 15M15 14L14 15" stroke="#8a959c" stroke-width="1.5"></path></svg>
    <input type="file" id="fbx-file" multiple hidden>
    <div class="fbx-ctx" id="fbx-ctx" role="menu" hidden></div>
    <div class="fbx-ctx" id="fbx-ctx2" role="menu" hidden></div>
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
        vault: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="12" cy="12" r="3.5"/><path d="M12 8.5v-1M12 16.5v-1M15.5 12h1M7.5 12h1M6 20v1.5M18 20v1.5"/>',
        share: '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        upload: '<path d="M12 16V4M6 10l6-6 6 6M4 20h16"/>', download: '<path d="M12 4v12M6 10l6 6 6-6M4 20h16"/>',
        dock: '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M9 4v16"/>', float: '<rect x="3" y="3" width="13" height="11" rx="1"/><path d="M8 18h11a2 2 0 0 0 2-2V8"/>',
        full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>', root: '<path d="M4 6h16v5H4zM4 13h16v5H4z"/><path d="M7 8.5h.01M7 15.5h.01"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        star: '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
        list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>', plus: '<path d="M12 5v14M5 12h14"/>',
        find: '<circle cx="11" cy="11" r="7"/><path d="M21 21l-5-5"/>', globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>', pathc: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M4 16V4h12"/><path d="M11 14h6"/>',
        tab: '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M3 7l2-3h6l2 3"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>',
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
        if (k === 'blank') return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" aria-hidden="true"></svg>';
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="' + (color || 'currentColor') + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + IC[k] + '</svg>';
    }
    var FOLDER = '<svg width="16" height="16" viewBox="0 0 24 24" fill="#f3c44b" stroke="#c99a1e" stroke-width="1.5" aria-hidden="true"><path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>';
    var FILE = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6b7a84" stroke-width="1.5" aria-hidden="true"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/></svg>';
    var UPROW = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5f6b73" stroke-width="2" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
    var IMG = /\.(jpe?g|png|gif|webp|bmp|ico|avif)$/i, VID = /\.(mp4|m4v|webm|ogv|mov)$/i, AUD = /\.(mp3|m4a|aac|wav|ogg|oga|opus|flac)$/i, PDF = /\.pdf$/i;

    // the two panels have the same elements; ids of the right one end in "-r". $() finds the element of the
    // panel whose state is in S (S.pi) - so the same code draws and runs either panel.
    var PIDS = { 'fbx-panel': 1, 'fbx-tabs': 1, 'fbx-back': 1, 'fbx-fwd': 1, 'fbx-up': 1, 'fbx-path': 1, 'fbx-note': 1, 'fbx-list': 1,
        'fbx-grid': 1, 'fbx-qf': 1, 'fbx-qfi': 1, 'fbx-sel': 1, 'fbx-free': 1, 'fbx-drop': 1 };
    var $ = function (id) { return document.getElementById(S.pi && PIDS[id] ? id + '-r' : id); };
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    var S = {
        me: null, set: null, locs: [], loc: null, path: '', list: null, items: [], view: [], ticked: {}, cur: 0,
        sort: { k: 'name', d: 1 }, back: [], fwd: [], filter: '', standalone: false, jobs: [], uploads: null, lastTouch: 0,
        as: '', chunk: CHUNK, tabs: [], tab: 0, qf: false, qfFrom: null, pi: 0, act: 0, dual: false
    };
    // what each panel has of its own; the active panel's is in S, the other one's in P[i]
    var PKEYS = ['loc', 'path', 'list', 'items', 'view', 'ticked', 'cur', 'sort', 'back', 'fwd', 'filter', 'tabs', 'tab', 'qf', 'qfFrom'];
    function panelState() {
        return { loc: null, path: '', list: null, items: [], view: [], ticked: {}, cur: 0, sort: { k: 'name', d: 1 }, back: [], fwd: [], filter: '',
            tabs: [], tab: 0, qf: false, qfFrom: null };
    }
    var P = [panelState(), panelState()];
    function swapTo(i) {
        if (i === S.pi) return;
        PKEYS.forEach(function (k) { P[S.pi][k] = S[k]; S[k] = P[i][k]; });
        S.pi = i;
    }
    // runs fn with panel i's state in S (and its elements for $), then puts the active panel back
    function withPanel(i, fn) {
        var prev = S.pi;
        swapTo(i);
        try { return fn(); } finally { swapTo(prev); }
    }
    function other() { return S.act ? 0 : 1; }
    function st(i) { return i === S.pi ? S : P[i]; }          // a panel's state, wherever it is now
    function setActive(i) {
        if (!S.dual) i = 0;
        S.act = i;
        swapTo(i);
        [0, 1].forEach(function (k) { var el = document.getElementById(k ? 'fbx-panel-r' : 'fbx-panel'); el.classList.toggle('fbx-act', k === i); el.classList.toggle('fbx-in', !!S.dual && k !== i); });
        if (S.me) { drawLocs(); drawKeys(); }
    }

    // --- server ---------------------------------------------------------------------------------------
    // The dashboard logs out after its "Web Access Timeout" unless it sees activity. Working in this app is
    // activity: the dashboard's timer is restarted (at most every 15 s), and when the app has not asked the NAS
    // anything for a minute, a short request keeps the login's session fresh on the NAS too.
    var KEEP = { touch: 0, ask: 0 };
    function touch() {
        var now = Date.now();
        if (now - KEEP.touch < 15000) return;
        KEEP.touch = now;
        // not while the dashboard holds its timer on purpose (stop_web_timeout(true), e.g. during a firmware update)
        try { if (typeof window.restart_web_timeout === 'function' && !window.disable_click_event) window.restart_web_timeout(); } catch (e) {}
    }
    function activity() {
        touch();
        if (S.me && S.me.how === 'dashboard' && Date.now() - KEEP.ask > 60000) api('keepalive');
    }
    // after the NAS's web server turned the page away, what the page asks by itself waits until this time
    var CALM = { until: 0 };
    function api(action, data) {
        data = data || {};
        data.action = action;
        var bg = action === 'dl_counts' || action === 'jobs' || !!data.passive;
        if (bg && Date.now() < CALM.until) return Promise.resolve({ ok: false, busy: true, error: 'The NAS is busy; the page asks again in a moment.' });
        if (S.as) data.as = S.as;
        if (!(action === 'dl_counts' || data.passive)) {           // what the page asks by itself is not activity
            touch();
            KEEP.ask = Date.now();
        }
        return fetch(BASE + 'api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-FileBrowser': '1' }, body: JSON.stringify(data) })
            .then(function (r) {
                // the NAS's web server turns requests away when too many come at once (429): wait, then ask again
                if (r.status === 429) {
                    var n = (data.tries429 || 0);
                    CALM.until = Math.max(CALM.until, Date.now() + 10000);
                    if (n < 4 && !bg) {
                        var wait = (parseInt(r.headers.get('Retry-After'), 10) || 0) * 1000 || [1500, 3000, 6000, 10000][n];
                        return new Promise(function (res) { setTimeout(res, wait); }).then(function () { data.tries429 = n + 1; return api(action, data); });
                    }
                    return { ok: false, busy: true, error: 'The NAS is busy: its web server turned the page\'s requests away (too many at once). Try again in a moment.' };
                }
                return r.text().then(function (t) {
                    // an empty 403 is not the app's (its refusals say why): the NAS's web server blocks the page for a while
                    if (r.status === 403 && !/^\s*\{/.test(t)) {
                        CALM.until = Math.max(CALM.until, Date.now() + 60000);
                        return { ok: false, busy: true, error: 'The NAS\'s web server is refusing the page for a while (it got too many requests from it). Wait a minute, then try again.' };
                    }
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
    function syncPanels() {
        S.set.panels = [0, 1].map(function (i) {
            var p = st(i);
            return { tabs: (p.tabs || []).map(function (t) { return { loc: t.loc, path: t.path, name: t.name || '', lock: t.lock || '' }; }), tab: p.tab || 0 };
        });
        S.set.dual = S.dual;
    }
    var SAVE = { t: 0, set: null };                       // a save waiting (shared by both panels)
    function saveSettings(now) {
        if (S.me) syncPanels();
        clearTimeout(SAVE.t);
        SAVE.set = S.set;
        SAVE.t = setTimeout(flushSettings, now ? 0 : 1500);
    }
    // send a waiting save now - before the settings are read again (work as another user), so nothing is lost
    function flushSettings() {
        clearTimeout(SAVE.t);
        var x = SAVE.set;
        SAVE.set = null;
        return x ? api('settings', { settings: x }) : Promise.resolve(null);
    }

    // --- locations and folders ----------------------------------------------------------------------------
    function locById(id) { for (var i = 0; i < S.locs.length; i++) if (S.locs[i].id === id) return S.locs[i]; return null; }
    function placeLabel(locId, path) {
        var l = locById(locId);
        return (l ? l.label : locId) + (path ? ' › ' + path.split('/').join(' › ') : '');
    }
    function drawLocs() {
        var aloc = st(S.act).loc;
        var fs = S.locs.some(function (l) { return l.kind !== 'share'; });
        $('fbx-locs-h').textContent = S.me.admin || fs ? 'NAS' : 'Your shares';
        var h = '';
        S.locs.forEach(function (l) {
            if (l.kind === 'root' && !S.set.hidden && !(aloc && aloc.id === l.id)) return;
            var sub = l.kind === 'root' ? '/ · the whole system' + (S.me.admin ? '' : ', as Linux allows') : l.kind === 'volume' ? (S.me.admin ? 'whole volume' : 'volume · as Linux allows') :
                l.kind === 'vault' ? 'unlocked vault' + (S.me.admin ? '' : ' · as Linux allows') : (l.access === 'ro' ? 'share · read only' : 'share');
            h += '<button type="button" class="fbx-loc' + (aloc && aloc.id === l.id ? ' fbx-on' : '') + '" data-id="' + esc(l.id) + '">' + (l.kind === 'root' ? svg('root', 16, '#5f6b73') : l.kind === 'volume' ? svg('vol', 16, '#5f6b73') : l.kind === 'vault' ? svg('vault', 16, '#5f6b73') : FOLDER) +
                '<span>' + esc(l.label) + '<small>' + sub + '</small></span>' + (l.access === 'ro' ? svg('lock', 13, '#5f6b73') : '') + '</button>';
        });
        $('fbx-locs').innerHTML = h || '<div class="fbx-empty">' + (S.as ? esc(S.as) + ' has' : 'You have') + ' no shares on this NAS' +
            (S.me.realAdmin && S.me.others === 'shares' ? ' (other users may only use their shares: Panel settings › Behaviour)' : '') + '.</div>';
        var favs = (S.set.favs || []).filter(function (f) { return locById(f.loc); });
        $('fbx-favs').innerHTML = favs.length ? '<h3 class="fbx-favh">Favourites</h3>' + favs.map(function (f, i) {
            var name = f.path ? f.path.split('/').pop() : locById(f.loc).label;
            return '<button type="button" class="fbx-loc" data-fav="' + i + '" title="' + esc(placeLabel(f.loc, f.path)) + '">' + svg('star', 16, '#c99a1e') +
                '<span>' + esc(name) + '<small>' + esc(placeLabel(f.loc, f.path)) + '</small></span></button>';
        }).join('') : '';
    }
    function tabNow() { return S.tabs[S.tab] || null; }
    // a locked tab keeps its folder: "locked" refuses, "newtab" opens the folder in a new tab, "dirs" allows it
    function go(locId, path, opts) {
        opts = opts || {};
        var l = locById(locId), pi = S.pi;
        if (!l) return Promise.resolve(false);
        path = (path || '').replace(/^\/+|\/+$/g, '');
        var t = tabNow(), moving = !S.loc || S.loc.id !== locId || S.path !== path;
        if (t && moving && !opts.tabSwitch && !opts.start) {
            if (t.lock === 'locked') { flash('This tab is locked to its folder (tab menu › Tab options).'); return Promise.resolve(false); }
            if (t.lock === 'newtab') return newTab(locId, path);
        }
        return api('list', { loc: locId, path: path }).then(function (r) {
            return withPanel(pi, function () {
                if (!r.ok) { if (!opts.quiet) alertBox('Cannot open this folder', r.error); return false; }
                if (!opts.nohist && S.loc && (S.loc.id !== locId || S.path !== r.list.path)) { S.back.push({ loc: S.loc.id, path: S.path, focus: curName() }); S.fwd = []; }
                var sameDir = S.loc && S.loc.id === locId && S.path === r.list.path;
                S.loc = l; S.path = r.list.path; S.list = r.list; S.items = r.list.items;
                if (!sameDir) {
                    S.ticked = {}; S.cur = 0;
                    if (!opts.keepFilter) { S.filter = ''; S.qf = false; $('fbx-qfi').value = ''; }
                }
                else { var still = {}; S.items.forEach(function (it) { if (S.ticked[it.n]) still[it.n] = 1; }); S.ticked = still; }
                if (!S.tabs.length) { S.tabs = [{ loc: locId, path: S.path, name: '', lock: '' }]; S.tab = 0; }
                var tb = S.tabs[S.tab];
                tb.loc = locId; tb.path = S.path;
                if (pi === S.act) {
                    S.set.last = { loc: locId, path: S.path };
                    if (S.standalone) history.replaceState(null, '', location.pathname + location.search + '#' + encodeURIComponent(locId) + ':' + encodeURIComponent(S.path));
                }
                saveSettings();
                drawTabs();
                if (pi === S.act) drawLocs();
                render(opts.focus || (sameDir ? curName() : null));
                return true;
            });
        });
    }
    function refresh() { return S.loc ? go(S.loc.id, S.path, { nohist: true, keepFilter: true, quiet: true }) : Promise.resolve(); }
    function refreshAll() { return Promise.all([0, 1].filter(function (i) { return i === 0 || S.dual; }).map(function (i) { return withPanel(i, refresh); })); }
    function goUp() {
        if (!S.path) return;
        var parts = S.path.split('/'), from = parts.pop();
        go(S.loc.id, parts.join('/'), { focus: from });
    }
    function histGo(fromStack, toStack) {
        var t = tabNow();
        if (t && t.lock === 'locked') { flash('This tab is locked to its folder.'); return; }
        var h = fromStack.pop();
        if (!h) return;
        toStack.push({ loc: S.loc.id, path: S.path, focus: curName() });
        go(h.loc, h.path, { nohist: true, focus: h.focus });
    }
    function flash(msg) {
        var el = $('fbx-toast');
        el.textContent = msg;
        el.hidden = false;
        clearTimeout(S.flashT);
        S.flashT = setTimeout(function () { el.hidden = true; }, 2600);
    }

    // --- the list ---------------------------------------------------------------------------------------
    var COLS = [
        { k: 'name', label: 'Name', w: 300, min: 120 }, { k: 'ext', label: 'Ext', w: 60 }, { k: 'size', label: 'Size', w: 100, r: true },
        { k: 'date', label: 'Modified', w: 150 }, { k: 'owner', label: 'Owner', w: 110 }, { k: 'perms', label: 'Rights', w: 100 }
    ];
    function docked() { return !S.standalone && S.set.window === 'docked'; }
    // warnings (Panel settings › Behaviour): each can be switched off, and all of them at once
    var WARNS = [['readonly', 'Read-only share (the note above the list)'], ['top', 'The protected top of the system, / (the note above the list)'],
        ['bigtar', 'Downloads as an archive larger than 2 GB (asks first)']];
    var NOTEX = {};                                       // notes closed with × in this page: name:location
    // PHP sends an empty map as [] - keys added to an array would be lost when saved
    function normSet(x) { ['widths', 'theme', 'warn'].forEach(function (k) { if (!x[k] || Array.isArray(x[k])) x[k] = {}; }); return x; }
    function warnOn(k) { return S.set.warnAll !== false && !(S.set.warn && S.set.warn[k] === false); }
    function warnOff(k) {
        S.set.warn[k] = false;
        saveSettings(true);
    }
    function shownCols() {
        if (docked()) return COLS.filter(function (c) { return c.k === 'name' || c.k === 'ext'; });   // the dashboard's pane is narrow
        return COLS.filter(function (c) { return c.k === 'name' || c.k === 'ext' || S.set.columns[c.k]; });   // Name and Ext always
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
    // the panels' colours (Panel settings › Style); "System default" is the File Browser's own look (fixed colours, not read from the computer)
    var THEME0 = { text: '#2b3135', bg: '#ffffff', bg2: '#ffffff', mark: '#2b3135', markBg: '#e3f1fb', cursor: '#0067a6', cursorText: '#ffffff', border: '#0067a6',
        inCursor: '#9fb0bb', inMark: '#7b8a94', pText: '#0067a6', pBg: '#ffffff', pInText: '#5f6b73', pInBg: '#f4f6f7',
        kExe: '#0b6b1d', kScript: '#3a9446', kMedia: '#1f5bd0', kDoc: '#7b3aa8',
        frame: true, useBorder: false, inverted: false, inactiveSel: false, dim: 100 };
    // "Nostalgic theme": the classic blue file manager look (Norton / Double Commander)
    var THEME_DC = { text: '#00ffff', bg: '#000080', bg2: '#000080', mark: '#ffff00', markBg: '#000080', cursor: '#00ffff', cursorText: '#000080', border: '#0078d7',
        inCursor: '#3c3c3c', inMark: '#800000', pText: '#ffffff', pBg: '#0078d7', pInText: '#000000', pInBg: '#f0f0f0',
        kExe: '#00ff00', kScript: '#c0dcc0', kMedia: '#ff00ff', kDoc: '#ffffff',
        frame: false, useBorder: false, inverted: false, inactiveSel: false, dim: 100 };
    // the colour lists' standard colours, as in Double Commander (its colour box); any other is "Custom"
    var STDCOLS = [['Black', '#000000'], ['Maroon', '#800000'], ['Green', '#008000'], ['Olive', '#808000'], ['Navy', '#000080'], ['Purple', '#800080'],
        ['Teal', '#008080'], ['Gray', '#808080'], ['Silver', '#c0c0c0'], ['Red', '#ff0000'], ['Lime', '#00ff00'], ['Yellow', '#ffff00'], ['Blue', '#0000ff'],
        ['Fuchsia', '#ff00ff'], ['Aqua', '#00ffff'], ['White', '#ffffff'], ['Money Green', '#c0dcc0'], ['Sky Blue', '#a6caf0'], ['Cream', '#fffbf0'], ['Medium Gray', '#a4a0a0']];
    function colName(v) {
        v = String(v).toLowerCase();
        for (var i = 0; i < STDCOLS.length; i++) if (STDCOLS[i][1] === v) return STDCOLS[i][0];
        return 'Custom ' + v;
    }
    function theme() { var t = {}, x = S.set.theme || {}; for (var k in THEME0) t[k] = x[k] !== undefined ? x[k] : THEME0[k]; return t; }
    function applyTheme(t) {
        t = t || theme();
        var w = $('fbx'), v = { text: t.text, bg: t.bg, bg2: t.bg2, mark: t.mark, markbg: t.markBg, cur: t.cursor, curtext: t.cursorText, border: t.border,
            incur: t.inCursor, inmark: t.inMark, ptext: t.pText, pbg: t.pBg, pintext: t.pInText, pinbg: t.pInBg, kexe: t.kExe, kscript: t.kScript, kmedia: t.kMedia, kdoc: t.kDoc };
        for (var k in v) w.style.setProperty('--t-' + k, v[k]);
        w.style.setProperty('--t-dim', String((t.dim || 100) / 100));
        w.style.setProperty('--t-line', t.bg.toLowerCase() === '#ffffff' ? '#eef1f3' : 'transparent');
        w.classList.toggle('fbx-frame', !!t.frame);
        w.classList.toggle('fbx-fill', !t.frame);
        w.classList.toggle('fbx-bord', !!t.useBorder);
        w.classList.toggle('fbx-inv', !!t.inverted);
        w.classList.toggle('fbx-insel', !!t.inactiveSel);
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
            var t = !!S.ticked[it.n], k = kindOf(it), cls = 'fbx-row ' + (it.d ? 'fbx-dir' : 'fbx-file') + (t ? ' fbx-tick' : '') + (S.cur === i + n ? ' fbx-cur' : '') + ((i + n) % 2 ? ' fbx-alt' : '') + (it.n.charAt(0) === '.' ? ' fbx-dot' : '') + (k ? ' fbx-k-' + k : '') + (cutHere && cutHere.indexOf(it.n) >= 0 ? ' fbx-cutrow' : '');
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
        grid.classList.toggle('fbx-oneclick', !!S.set.oneClick);
        $('fbx-qf').hidden = !S.qf;
        drawPath();
        drawStatus();
        if (S.pi === S.act) drawKeys();
        $('fbx-hidden').setAttribute('aria-pressed', S.set.hidden ? 'true' : 'false');
        $('fbx-back').disabled = !S.back.length;
        $('fbx-fwd').disabled = !S.fwd.length;
        $('fbx-up').disabled = !S.path;
        var ro = S.loc && S.loc.access !== 'rw', top = rootTop(), nk = ro ? 'readonly' : top ? 'top' : '';
        if (nk && (!warnOn(nk) || NOTEX[nk + ':' + S.loc.id])) nk = '';
        $('fbx-note').hidden = !nk;
        if (nk) $('fbx-note').innerHTML = '<span>' + esc(nk === 'readonly' ? 'Read only: you can open, view, download and copy from "' + S.loc.label + '", but not change it.' :
            'The top of the system (/) is protected: here you can view (F3), make a new folder (F7) and see the properties (Alt+Enter). Open a folder to work inside it.') + '</span>' +
            '<button type="button" data-nk="' + nk + '" data-never="1" title="Turn this warning off (Panel settings › Behaviour › Warnings)">Don\'t show again</button>' +
            '<button type="button" class="fbx-nx" data-nk="' + nk + '" title="Close (it shows again after a reload)" aria-label="Close">×</button>';
        scrollToCur();
        keepFocus();
    }
    // the keys stay with the panel: when what had the focus went away (the filter box closed as Enter opened a
    // folder, a location button drawn again), the active panel takes it - unless the user was busy elsewhere
    var LASTIN = false;
    function keepFocus() {
        if (S.pi !== S.act || modalStack.length || !LASTIN) return;
        var a = document.activeElement;
        if (!a || a === document.body || !document.contains(a) || (a.offsetParent === null && $('fbx').contains(a))) $('fbx-panel').focus({ preventScroll: true });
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
            rename: !!it && !keep, info: !!it, upload: !keep, download: !none, cpath: !none, wget: !!(S.me && S.me.wget) && !keep && !!S.loc,
            dllists: !!(S.me && S.me.wget)
        };
    }
    function drawKeys() {
        var ok = cmdState();
        var keys = [['F3', 'View', 'view'], ['F4', 'Edit', 'edit'], ['F5', 'Copy', 'copy'], ['F6', 'Move', 'move'], ['F7', 'New folder', 'mkdir'],
            ['F8', 'Delete', 'delete'], ['F2', 'Rename', 'rename'], ['Alt+Enter', 'Properties', 'info'], ['upload', 'Upload', 'upload'], ['download', 'Download', 'download']];
        $('fbx-keys').innerHTML = keys.map(function (k) {
            var lead = k[0] === 'upload' || k[0] === 'download' ? svg(k[0], 16, '#0067a6') : '<b>' + k[0] + '</b>';
            var dl = k[2] === 'download', soft = dl && !ok.download && ok.wget;
            return '<button type="button" data-cmd="' + k[2] + '"' + (ok[k[2]] || soft ? '' : ' disabled') + (soft ? ' class="fbx-soft"' : '') +
                (dl ? ' title="Download the ticked items (or the one under the cursor) to this computer (Ctrl+D; several come as one .tar file)' +
                    (ok.wget ? '. Shift+click: Download manager - download from a URL or a local AI model into this folder' : '') + '"' : '') + '>' + lead + ' ' + k[1] + '</button>';
        }).join('');
    }

    // --- menus (right-click): the file menu, the tab menu, favourites. Items are divs, not buttons: the dashboard's
    // own CSS draws lines around buttons.
    function menuShow(items, x, y, sub) {
        var m = $(sub ? 'fbx-ctx2' : 'fbx-ctx');
        if (!sub) $('fbx-ctx2').hidden = true;
        var clean = [], last = '-';
        items.forEach(function (it) { if (it === '-') { if (last !== '-') clean.push('-'); last = '-'; } else if (it) { clean.push(it); last = it; } });
        while (clean.length && clean[clean.length - 1] === '-') clean.pop();
        if (!clean.length) { m.hidden = true; return; }
        m._items = clean;
        m.innerHTML = clean.map(function (it, i) {
            if (it === '-') return '<div class="fbx-sep" role="separator"></div>';
            return '<div class="fbx-mi' + (it.disabled ? ' fbx-dis' : '') + '" role="menuitem" tabindex="-1" data-mi="' + i + '"' + (it.id ? ' data-ctx="' + it.id + '"' : '') + '>' +
                (it.checked !== undefined ? '<b class="fbx-chk">' + (it.checked ? (it.check ? '✓' : '●') : '') + '</b>' : svg(it.icon || 'blank', 16, '#3d474d')) +
                '<span>' + esc(it.label) + '</span><kbd>' + (it.sub ? '›' : esc(it.key || '')) + '</kbd></div>';
        }).join('');
        m.hidden = false;
        var r = m.getBoundingClientRect();
        m.style.left = Math.max(4, Math.min(x, window.innerWidth - r.width - 4)) + 'px';
        m.style.top = Math.max(4, Math.min(y, window.innerHeight - r.height - 4)) + 'px';
        var first = m.querySelector('.fbx-mi:not(.fbx-dis)');
        if (first) first.focus();
    }
    function menuClose(keepFocus) {
        var a = $('fbx-ctx'), b = $('fbx-ctx2'), was = !a.hidden;
        a.hidden = true; b.hidden = true;
        if (was && !keepFocus) $('fbx-panel').focus({ preventScroll: true });
    }
    function menuPick(m, el) {
        var it = m._items[+el.getAttribute('data-mi')];
        if (!it || it.disabled) return;
        if (it.sub) { var r = el.getBoundingClientRect(); menuShow(it.sub, r.right - 4, r.top, true); return; }
        menuClose();
        it.run();
    }
    function bindMenu(m) {
        m.addEventListener('click', function (e) { var el = e.target.closest('.fbx-mi'); if (el) menuPick(m, el); });
        m.addEventListener('mouseover', function (e) {
            var el = e.target.closest('.fbx-mi');
            if (!el) return;
            el.focus();
            var it = m._items[+el.getAttribute('data-mi')];
            if (m.id === 'fbx-ctx') { if (it && it.sub) menuPick(m, el); else $('fbx-ctx2').hidden = true; }
        });
        m.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        m.addEventListener('keydown', function (e) {
            var items = Array.prototype.slice.call(m.querySelectorAll('.fbx-mi:not(.fbx-dis)')), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { if (m.id === 'fbx-ctx2') { m.hidden = true; var p = $('fbx-ctx').querySelector('.fbx-mi'); if (p) p.focus(); } else menuClose(); }
            else if (e.key === 'ArrowDown') items[(i + 1) % items.length].focus();
            else if (e.key === 'ArrowUp') items[(i - 1 + items.length) % items.length].focus();
            else if (e.key === 'Home') items[0].focus();
            else if (e.key === 'End') items[items.length - 1].focus();
            else if (e.key === 'Enter' || e.key === ' ' || (e.key === 'ArrowRight' && i >= 0)) { if (i >= 0) menuPick(m, items[i]); }
            else if (e.key === 'ArrowLeft' && m.id === 'fbx-ctx2') { m.hidden = true; var q = $('fbx-ctx').querySelector('.fbx-mi'); if (q) q.focus(); }
            else if (e.key === 'Tab') menuClose();
            else return;
            e.preventDefault(); e.stopPropagation();
        });
    }
    var CTX = [['view', 'View', 'eye', 'F3'], ['edit', 'Edit', 'pencil', 'F4'], '-',
        ['cut', 'Cut', 'cut', 'Ctrl+X'], ['copyc', 'Copy', 'copy', 'Ctrl+C'], ['paste', 'Paste', 'paste', 'Ctrl+V'], '-',
        ['copy', 'Copy to...', 'copyto', 'F5'], ['move', 'Move to...', 'moveto', 'F6'], '-',
        ['delete', 'Delete', 'trash', 'F8'], ['rename', 'Rename', 'rename', 'F2'], '-',
        ['download', 'Download', 'download', 'Ctrl+D'], ['wget', 'Download manager...', 'globe', 'Shift+Download'], ['dllists', 'Download lists...', 'list', ''], ['cpath', 'Copy full path', 'pathc', 'Ctrl+Shift+C'], '-',
        ['info', 'Properties', 'info', 'Alt+Enter']];
    // the file menu: only what can run here
    function ctxMenu(x, y, noItem) {
        var ok = cmdState(noItem);
        menuShow(CTX.map(function (c) {
            if (c === '-') return '-';
            if (!ok[c[0]]) return null;
            return { id: c[0], label: c[1], icon: c[2], key: c[3], run: function () { cmd(c[0]); } };
        }), x, y);
    }
    function ctxClose() { menuClose(); }
    // right-click on the column headers: which columns are shown (Name and Ext always), and the panel settings
    function colMenu(x, y) {
        var items = [{ label: 'Name', check: true, checked: true, disabled: true }, { label: 'Ext', check: true, checked: true, disabled: true }, '-'];
        COLS.slice(2).forEach(function (c) {
            items.push({ id: 'col-' + c.k, label: c.label, check: true, checked: !!S.set.columns[c.k], run: function () {
                S.set.columns[c.k] = !S.set.columns[c.k];
                saveSettings(true);
                renderAll();
            } });
        });
        if (docked()) items.push({ label: 'Shown in Floating and Full screen', icon: 'info', disabled: true });
        items.push('-', { id: 'settings', label: 'Panel settings...', icon: 'gear', run: function () { settingsDlg(); } });
        menuShow(items, x, y);
    }

    // --- tabs (each panel has its own; kept in the settings) ---------------------------------------------------
    function tabTitle(t) {
        if (t.name) return t.name;
        if (t.path) return t.path.split('/').pop();
        var l = locById(t.loc);
        return l ? l.label : '?';
    }
    function drawTabs() {
        var many = S.tabs.length > 1;
        $('fbx-tabs').innerHTML = S.tabs.map(function (t, i) {
            return '<div class="fbx-tab' + (i === S.tab ? ' fbx-on' : '') + '" role="tab" aria-selected="' + (i === S.tab) + '" data-tab="' + i + '" title="' + esc(placeLabel(t.loc, t.path)) + '">' +
                (t.lock ? svg('lock', 11, '#5f6b73') : '') + '<span>' + esc(tabTitle(t)) + '</span>' + (many && !t.lock ? '<i data-tclose="' + i + '" title="Close tab">×</i>' : '') + '</div>';
        }).join('');
    }
    function switchTab(i) {
        if (i === S.tab || !S.tabs[i]) return Promise.resolve(false);
        var old = S.tabs[S.tab];
        if (old) { old.focus = curName(); old.back = S.back; old.fwd = S.fwd; }
        S.tab = i;
        var t = S.tabs[i];
        S.back = t.back || []; S.fwd = t.fwd || [];
        drawTabs();
        return go(t.loc, t.path, { nohist: true, tabSwitch: true, focus: t.focus, quiet: true }).then(function (ok) {
            if (!ok) { var l = S.locs[0]; t.loc = l.id; t.path = ''; return go(l.id, '', { nohist: true, tabSwitch: true }); }
            return ok;
        });
    }
    function newTab(locId, path) {
        var old = S.tabs[S.tab];
        if (old) { old.focus = curName(); old.back = S.back; old.fwd = S.fwd; }
        S.tabs.splice(S.tab + 1, 0, { loc: locId, path: path || '', name: '', lock: '' });
        S.tab = S.tab + 1;
        S.back = []; S.fwd = [];
        drawTabs();
        return go(locId, path || '', { nohist: true, tabSwitch: true });
    }
    function closeTab(i) {
        var t = S.tabs[i];
        if (!t || S.tabs.length < 2) return;
        if (t.lock) { flash('Unlock the tab first (tab menu › Tab options › Normal).'); return; }
        S.tabs.splice(i, 1);
        if (i < S.tab) { S.tab--; drawTabs(); saveSettings(); return; }
        if (i > S.tab) { drawTabs(); saveSettings(); return; }
        S.tab = Math.min(i, S.tabs.length - 1);
        var n = S.tabs[S.tab];
        S.back = n.back || []; S.fwd = n.fwd || [];
        go(n.loc, n.path, { nohist: true, tabSwitch: true, focus: n.focus, quiet: true });
    }
    function closeTabs(which) {
        var cur = S.tabs[S.tab], seen = {};
        S.tabs.forEach(function (t) { if (t === cur || t.lock) seen[t.loc + '|' + t.path] = 1; });
        S.tabs = S.tabs.filter(function (t) {
            if (t === cur || t.lock) return true;
            if (which === 'others') return false;
            var k = t.loc + '|' + t.path;
            if (seen[k]) return false;
            seen[k] = 1;
            return true;
        });
        S.tab = S.tabs.indexOf(cur);
        drawTabs();
        saveSettings();
    }
    function isFav(locId, path) { return (S.set.favs || []).some(function (f) { return f.loc === locId && f.path === path; }); }
    function toggleFav(locId, path) {
        var f = S.set.favs || [];
        if (isFav(locId, path)) S.set.favs = f.filter(function (x) { return !(x.loc === locId && x.path === path); });
        else { f.push({ loc: locId, path: path }); S.set.favs = f.slice(-50); }
        saveSettings(true);
        drawLocs();
    }
    function tabMenu(x, y, i) {
        var t = S.tabs[i], it = i === S.tab ? itemAt(S.cur) : null, here = { id: t.loc, path: t.path };
        var lockItem = function (v, label) { return { label: label, checked: (t.lock || '') === v, run: function () { t.lock = v; drawTabs(); saveSettings(); } }; };
        var favs = (S.set.favs || []).filter(function (f) { return locById(f.loc); });
        menuShow([
            { label: 'New tab', icon: 'tab', run: function () { newTab(here.id, here.path); } },
            { label: 'Open folder in a new tab', icon: 'share', disabled: !(it && it.d), run: function () { newTab(S.loc.id, (S.path ? S.path + '/' : '') + it.n); } },
            { label: 'Rename tab...', icon: 'rename', run: function () {
                prompt('Rename tab', 'Name (empty: the folder\'s name)', t.name || tabTitle(t), 'Rename', function () { return ''; }).then(function (n) {
                    if (n === null) return;
                    t.name = n.slice(0, 60); drawTabs(); saveSettings();
                });
            } },
            '-',
            { label: 'Close tab', icon: 'x', disabled: S.tabs.length < 2 || !!t.lock, run: function () { closeTab(i); } },
            { label: 'Close all other tabs', icon: 'blank', disabled: S.tabs.length < 2, run: function () { if (i !== S.tab) switchTab(i).then(function () { closeTabs('others'); }); else closeTabs('others'); } },
            { label: 'Close duplicate tabs', icon: 'blank', disabled: S.tabs.length < 2, run: function () { closeTabs('dups'); } },
            '-',
            { label: 'Tab options', icon: 'lock', sub: [lockItem('', 'Normal'), lockItem('locked', 'Locked'), lockItem('dirs', 'Locked with folder changes allowed'),
                lockItem('newtab', 'Locked with folders opened in new tabs')] },
            '-',
            { label: 'Switch to next tab', icon: 'fwd', disabled: S.tabs.length < 2, run: function () { switchTab((S.tab + 1) % S.tabs.length); } },
            { label: 'Switch to previous tab', icon: 'back', disabled: S.tabs.length < 2, run: function () { switchTab((S.tab - 1 + S.tabs.length) % S.tabs.length); } },
            '-',
            { label: isFav(here.id, here.path) ? 'Remove this folder from favourites' : 'Add this folder to favourites', icon: 'star', run: function () { toggleFav(here.id, here.path); } },
            { label: 'Favourite folders', icon: 'star', disabled: !favs.length, sub: favs.map(function (f) {
                return { label: placeLabel(f.loc, f.path), icon: 'share', run: function () { go(f.loc, f.path); } };
            }) }
        ], x, y);
    }
    function favMenu(x, y, i) {
        var f = (S.set.favs || [])[i];
        if (!f) return;
        menuShow([
            { label: 'Open', icon: 'share', run: function () { go(f.loc, f.path); } },
            { label: 'Open in a new tab', icon: 'tab', run: function () { newTab(f.loc, f.path); } },
            '-',
            { label: 'Remove from favourites', icon: 'x', run: function () { toggleFav(f.loc, f.path); } }
        ], x, y);
    }

    // --- cut / copy / paste inside the File Browser -------------------------------------------------------------
    function clipSet(op) {
        var t = targets();
        if (!t.length) return;
        S.clip = { op: op, loc: S.loc.id, path: S.path, names: t, label: S.loc.label };
        render(curName());
    }
    function paste() {
        var c = S.clip;
        if (!c || !S.loc || S.loc.access !== 'rw' || rootTop()) return;
        runCopyMove(c.op === 'cut' ? 'move' : 'copy', { loc: c.loc, path: c.path }, c.names, { loc: S.loc.id, path: S.path }, 'ask', '');
        if (c.op === 'cut') S.clip = null;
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
        if (S.pi === S.act) drawKeys();
    }
    function toggleTick(name) {
        if (S.ticked[name]) delete S.ticked[name]; else S.ticked[name] = 1;
        var i = -1;
        for (var j = 0; j < S.view.length; j++) if (S.view[j].n === name) { i = j; break; }
        var row = $('fbx-grid').querySelectorAll('.fbx-row')[i + (S.path ? 1 : 0)];
        if (row) { row.classList.toggle('fbx-tick', !!S.ticked[name]); row.querySelector('input').checked = !!S.ticked[name]; }
        drawStatus();
        if (S.pi === S.act) drawKeys();
    }
    function openItem(it, how) {
        if (!it) { goUp(); return; }
        if (it.d) { go(S.loc.id, (S.path ? S.path + '/' : '') + it.n); return; }
        if (how === 'download') { download([it.n]); return; }
        if (how === 'tick') { toggleTick(it.n); return; }
        view(it);
    }
    function itemAt(i) { return S.path ? (i === 0 ? null : S.view[i - 1]) : S.view[i]; }

    // --- quick filter: typing in the list filters it (the box at the bottom); Esc clears it -------------------
    function qfOpen(ch) {
        if (!S.qf) { S.qf = true; S.qfFrom = curName(); }
        var i = $('fbx-qfi');
        i.value = (S.filter || '') + (ch || '');
        $('fbx-qf').hidden = false;
        qfApply(i.value);
        i.focus();
        i.setSelectionRange(i.value.length, i.value.length);
    }
    function qfApply(v) {
        S.filter = v;
        S.cur = 0;
        render();
        if (S.path && S.view.length) setCur(1);              // the first match, not ".."
    }
    function qfClose(restore) {
        var from = S.qfFrom;
        S.qf = false; S.filter = ''; S.qfFrom = null;
        $('fbx-qfi').value = '';
        render(restore ? from : curName());
        $('fbx-panel').focus({ preventScroll: true });
    }

    // --- + - * : tick by mask, untick by mask, invert (as in Double Commander) ---------------------------------
    var MASKS = [['Pictures', '*.jpg;*.jpeg;*.png;*.gif;*.webp;*.heic;*.bmp;*.tif;*.tiff'], ['Videos', '*.mp4;*.mkv;*.avi;*.mov;*.wmv;*.m4v;*.webm;*.mpg'],
        ['Music', '*.mp3;*.flac;*.wav;*.m4a;*.aac;*.ogg;*.wma'], ['Documents', '*.txt;*.pdf;*.doc;*.docx;*.xls;*.xlsx;*.odt;*.ods;*.ppt;*.pptx;*.csv;*.md'],
        ['Archives', '*.zip;*.rar;*.7z;*.tar;*.gz;*.tgz;*.bz2;*.xz'], ['Programs and scripts', '*.exe;*.msi;*.bin;*.run;*.sh;*.py;*.bat;*.cmd;*.ps1']];
    function maskRes(mask, cs) {
        var parts = mask.split(';').map(function (m) { return m.trim(); }).filter(Boolean);
        if (!parts.length) parts = ['*'];
        return parts.map(function (m) { return new RegExp('^' + m.replace(/[.+^${}()|\\]/g, '\\$&').replace(/\*/g, '.*').replace(/\?/g, '.') + '$', cs ? '' : 'i'); });
    }
    function selectMask(on) {
        var recent = S.masks || [];
        modal({ title: on ? 'Select mask' : 'Unselect mask',
            body: '<label class="fbx-field"><span>Input mask</span><input type="text" id="fbx-mask" list="fbx-masks" value="' + esc(S.lastMask || '*') + '" autofocus spellcheck="false"></label>' +
                '<datalist id="fbx-masks">' + recent.map(function (m) { return '<option value="' + esc(m) + '">'; }).join('') + '</datalist>' +
                '<label><input type="checkbox" id="fbx-mask-cs"' + (S.maskCs ? ' checked' : '') + '> Case sensitive</label>' +
                '<label><input type="checkbox" id="fbx-mask-d"' + (S.maskDirs ? ' checked' : '') + '> Folders too (also for * invert)</label>' +
                '<div class="fbx-sec">Or select a predefined type</div><div class="fbx-tree" style="height:auto;max-height:180px" id="fbx-mask-pre">' +
                MASKS.map(function (m) { return '<button type="button" data-mask="' + esc(m[1]) + '"><b>' + esc(m[0]) + '</b> <span class="fbx-hint">' + esc(m[1]) + '</span></button>'; }).join('') + '</div>' +
                '<div class="fbx-hint">* any characters, ? one character; several masks separated by ; (for example *.jpg;*.png).</div><div class="fbx-err" id="fbx-mask-err"></div>',
            buttons: [{ label: 'Cancel', value: null }, { label: 'OK', cls: 'fbx-pri', action: function (m) {
                var mask = m.querySelector('#fbx-mask').value.trim() || '*', cs = m.querySelector('#fbx-mask-cs').checked, dirs = m.querySelector('#fbx-mask-d').checked, res;
                try { res = maskRes(mask, cs); } catch (e) { m.querySelector('#fbx-mask-err').textContent = 'This mask cannot be used: ' + e.message; return false; }
                S.lastMask = mask; S.maskCs = cs; S.maskDirs = dirs;
                S.masks = [mask].concat(recent.filter(function (x) { return x !== mask; })).slice(0, 12);
                S.view.forEach(function (it) {
                    if (it.d && !dirs) return;
                    if (!res.some(function (re) { return re.test(it.n); })) return;
                    if (on) S.ticked[it.n] = 1; else delete S.ticked[it.n];
                });
                render(curName());
            } }],
            onClick: function (e, m) { var b = e.target.closest('[data-mask]'); if (b) { m.querySelector('#fbx-mask').value = b.getAttribute('data-mask'); m.querySelector('#fbx-mask').focus(); } }
        });
    }
    function invertTicks() {
        S.view.forEach(function (it) { if (it.d && !S.maskDirs) return; if (S.ticked[it.n]) delete S.ticked[it.n]; else S.ticked[it.n] = 1; });
        render(curName());
    }

    // --- full paths to the clipboard (administrators: the NAS's path; others: the network path) ----------------
    function fullPath(name) {
        if (S.me.admin && S.list && S.list.real) return (S.list.real === '/' ? '' : S.list.real) + '/' + name;
        return '\\\\' + (S.me.host || 'NAS') + '\\' + S.loc.label + (S.path ? '\\' + S.path.split('/').join('\\') : '') + '\\' + name;
    }
    function copyText(text, done) {
        var fallback = function () {
            var ta = document.createElement('textarea'), ok = false;
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed'; ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try { ok = document.execCommand('copy'); } catch (e) {}
            ta.remove();
            $('fbx-panel').focus({ preventScroll: true });
            if (ok) done(); else alertBox('Copy', 'The browser did not allow copying. Here it is to copy by hand:\n\n' + text);
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback);
        else fallback();
    }
    function copyPaths(names) {
        var t = names.map(fullPath).join('\n');
        copyText(t, function () { flash(names.length === 1 ? 'Copied: ' + t : 'Copied ' + names.length + ' paths'); });
    }

    // --- dialogs -------------------------------------------------------------------------------------------
    var modalStack = [];
    // a window over the page: it can be dragged by its title bar; once placed (dragged, or o.place for one that
    // changes size), it grows to the right and down from its top left corner and is kept on the screen
    function modal(o) {
        var root = $('fbx-modal'), m = document.createElement('div'), back = document.activeElement;
        m.className = 'fbx-mlayer';
        m.innerHTML = '<div class="fbx-dlg' + (o.wide ? ' fbx-wide' : '') + (o.size ? ' fbx-' + o.size : '') + '"><div class="fbx-dh"><h2' + (o.headLeft ? ' style="flex:0 1 auto"' : '') + '>' + esc(o.title) + '</h2>' +
            (o.headLeft ? o.headLeft + '<span style="flex:1"></span>' : '') + (o.headExtra || '') +
            '<button type="button" class="fbx-btn" data-x="1" aria-label="Close" style="border:0;font-size:18px;padding:0 6px">×</button></div><div class="fbx-db">' + (o.body || '') + '</div>' +
            (o.buttons ? '<div class="fbx-df">' + o.buttons.map(function (b, i) { return '<button type="button" class="fbx-btn' + (b.cls ? ' ' + b.cls : '') + '" data-b="' + i + '">' + esc(b.label) + '</button>'; }).join('') + '</div>' : '') + '</div>';
        root.appendChild(m);
        root.classList.add('fbx-show');
        var dlg = m.firstChild, ro = null;
        var top = function () { return modalStack[modalStack.length - 1] === close; };
        var close = function (v) {
            var i = modalStack.indexOf(close);
            if (i < 0) return;
            modalStack.splice(i, 1);
            if (ro) ro.disconnect();
            document.removeEventListener('keydown', onKey, true);
            if (m.parentNode) m.parentNode.removeChild(m);
            if (!modalStack.length) root.classList.remove('fbx-show');
            if (o.onClose) o.onClose(v);
            // back to the window below, or to the list - unless the closing opened another window
            if (modalStack.length) { if (back && document.contains(back)) back.focus({ preventScroll: true }); return; }
            $('fbx-panel').focus({ preventScroll: true });
            setTimeout(function () { if (!modalStack.length && !root.classList.contains('fbx-show')) $('fbx-panel').focus({ preventScroll: true }); }, 0);
        };
        var onKey = function (e) {
            if (!top()) return;                                         // a window over this one has the keys
            if (!document.getElementById('fbx-ctx').hidden) return;     // a menu opened from the window has them
            var asked = false;
            if (e.key === 'Enter' && o.onKey) {                         // the window may use Enter itself (a search box)
                asked = true;
                o.onKey(e);
                if (e.defaultPrevented) { e.stopPropagation(); return; }
            }
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (!o.beforeClose || o.beforeClose()) close(null); }
            else if (e.key === 'Enter' && o.enter !== false && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON') {
                var pri = (o.buttons || []).findIndex(function (b) { return b.cls && b.cls.indexOf('fbx-pri') >= 0 || b.cls === 'fbx-danger'; });
                if (pri >= 0) { e.preventDefault(); m.querySelector('[data-b="' + pri + '"]').click(); }
            } else if (o.onKey && !asked) o.onKey(e);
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
        // placing and moving
        var place = function (x, y) {
            var w = dlg.offsetWidth, h = dlg.offsetHeight;
            dlg.classList.add('fbx-placed');
            dlg.style.left = Math.round(Math.max(4, Math.min(x, innerWidth - w - 4))) + 'px';
            dlg.style.top = Math.round(Math.max(4, Math.min(y, innerHeight - h - 4))) + 'px';
        };
        var keepIn = function () { if (dlg.classList.contains('fbx-placed')) place(parseFloat(dlg.style.left) || 0, parseFloat(dlg.style.top) || 0); };
        var pin = function () { if (dlg.classList.contains('fbx-placed')) return; var r = dlg.getBoundingClientRect(); place(r.left, r.top); };
        if (window.ResizeObserver) { ro = new ResizeObserver(keepIn); ro.observe(dlg); }
        if (o.resizable) {
            // resized at the bottom right corner; never smaller than its title bar, its buttons and a few lines
            dlg.classList.add('fbx-rsz');
            var df = dlg.querySelector('.fbx-df');
            dlg.style.minHeight = Math.min(innerHeight - 8, dlg.querySelector('.fbx-dh').offsetHeight + (df ? df.offsetHeight : 0) + 150) + 'px';
            pin();
        }
        dlg.querySelector('.fbx-dh').addEventListener('mousedown', function (e) {
            if (e.button !== 0 || e.target.closest('button, a, input, select, textarea, label')) return;
            e.preventDefault();
            pin();
            var x0 = e.clientX - parseFloat(dlg.style.left), y0 = e.clientY - parseFloat(dlg.style.top);
            var mv = function (ev) {
                dlg.style.left = Math.round(Math.max(40 - dlg.offsetWidth, Math.min(ev.clientX - x0, innerWidth - 40))) + 'px';
                dlg.style.top = Math.round(Math.max(0, Math.min(ev.clientY - y0, innerHeight - 30))) + 'px';
            };
            var up = function () { document.removeEventListener('mousemove', mv); document.removeEventListener('mouseup', up); };
            document.addEventListener('mousemove', mv); document.addEventListener('mouseup', up);
        });
        var f = m.querySelector('[autofocus]') || m.querySelector('.fbx-pri') || m.querySelector('[data-x]');
        if (f) setTimeout(function () { f.focus(); if (f.select && f.type === 'text') f.select(); }, 0);
        if (o.init) o.init(m);
        return { close: close, el: m, dlg: dlg, place: place };
    }
    // choose a folder of a location: double-click (or Enter) opens one, Backspace goes up; Choose takes the
    // highlighted folder, or the open one when none is highlighted
    function folderPicker(locId, path, home) {
        return new Promise(function (done) {
            var cur = { loc: locId, path: path || '' }, dirs = [], sel = -1, sort = 1, out = null;
            var d = modal({ title: 'Choose a folder', size: 'mid', enter: false,
                body: '<div class="fbx-field"><span>Location</span><div class="fbx-row2"><select id="fp-loc">' + S.locs.map(function (l) { return '<option value="' + esc(l.id) + '"' + (l.id === cur.loc ? ' selected' : '') + '>' + esc(l.label) + '</option>'; }).join('') + '</select>' +
                    (home ? '<button type="button" class="fbx-btn" id="fp-home" title="' + esc(placeLabel(home.loc, home.path)) + '">Current path</button>' : '') + '</div></div>' +
                    '<div class="fbx-fpath" id="fp-path"></div><div class="fbx-flist" id="fp-list" tabindex="0" role="listbox"></div><div class="fbx-hint" id="fp-sel"></div>',
                buttons: [{ label: 'Cancel', value: null }, { label: 'Choose', cls: 'fbx-pri', action: function () { out = chosen(); } }],
                onKey: function (e) {
                    if (e.target.id !== 'fp-list') return;
                    var k = e.key, n = dirs.length + (cur.path ? 1 : 0);
                    if (k === 'ArrowDown') sel = Math.min(n - 1, sel + 1);
                    else if (k === 'ArrowUp') sel = Math.max(0, sel - 1);
                    else if (k === 'Home') sel = 0;
                    else if (k === 'End') sel = n - 1;
                    else if (k === 'Enter') { if (sel >= 0) openRow(sel); }
                    else if (k === 'Backspace') { if (cur.path) up(); }
                    else return;
                    e.preventDefault();
                    mark();
                },
                onClick: function (e) {
                    if (e.target.id === 'fp-home') { load(home); return; }
                    var h = e.target.closest('[data-fpsort]');
                    if (h) {
                        var b = cur.path ? 1 : 0, name = sel >= b ? dirs[sel - b] : null;
                        sort = -sort; dirs.sort(cmp);
                        if (name !== null && name !== undefined) sel = dirs.indexOf(name) + b;
                        draw(); return;
                    }
                    var r = e.target.closest('[data-fpi]');
                    if (r) { sel = +r.getAttribute('data-fpi'); mark(); d.el.querySelector('#fp-list').focus(); }
                },
                onClose: function () { done(out); } });
            var list = d.el.querySelector('#fp-list');
            list.addEventListener('dblclick', function (e) { var r = e.target.closest('[data-fpi]'); if (r) openRow(+r.getAttribute('data-fpi')); });
            d.el.querySelector('#fp-loc').addEventListener('change', function (e) { load({ loc: e.target.value, path: '' }); });
            function cmp(a, b) { a = a.toLowerCase(); b = b.toLowerCase(); return (a < b ? -1 : a > b ? 1 : 0) * sort; }
            function chosen() { var b = cur.path ? 1 : 0; return sel >= b && dirs[sel - b] ? { loc: cur.loc, path: (cur.path ? cur.path + '/' : '') + dirs[sel - b] } : { loc: cur.loc, path: cur.path }; }
            function up() { var p = cur.path.split('/'), was = p.pop(); load({ loc: cur.loc, path: p.join('/') }, was); }
            function openRow(i) { if (cur.path && i === 0) return up(); load(chosen()); }
            function load(to, focus) {
                api('list', { loc: to.loc, path: to.path }).then(function (r) {
                    if (!r.ok) { alertBox('Choose a folder', r.error); return; }
                    cur = { loc: to.loc, path: r.list.path };
                    dirs = r.list.items.filter(function (it) { return it.d && (S.set.hidden || it.n.charAt(0) !== '.'); }).map(function (it) { return it.n; }).sort(cmp);
                    sel = focus ? dirs.indexOf(focus) + (cur.path ? 1 : 0) : -1;
                    d.el.querySelector('#fp-loc').value = cur.loc;
                    draw();
                    list.focus();
                });
            }
            function draw() {
                var rows = (cur.path ? ['..'] : []).concat(dirs);
                d.el.querySelector('#fp-path').textContent = placeLabel(cur.loc, cur.path);
                list.innerHTML = '<div class="fbx-th"><button type="button" data-fpsort="1">Folder ' + (sort > 0 ? '▲' : '▼') + '</button></div>' +
                    rows.map(function (n, i) { return '<div class="fbx-fpr" data-fpi="' + i + '" role="option">' + (n === '..' ? svg('up', 16, '#5f6b73') : FOLDER) + '<span>' + esc(n) + '</span></div>'; }).join('') +
                    (rows.length ? '' : '<div class="fbx-empty">No folders here.</div>');
                mark();
            }
            // the highlighted row, without drawing the list again (so a double-click still finds its row)
            function mark() {
                list.querySelectorAll('.fbx-fpr').forEach(function (r) { r.classList.toggle('fbx-cur', +r.getAttribute('data-fpi') === sel); });
                var c = list.querySelector('.fbx-cur');
                if (c) { if (c.offsetTop - 30 < list.scrollTop) list.scrollTop = c.offsetTop - 30; else if (c.offsetTop + c.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = c.offsetTop + c.offsetHeight - list.clientHeight; }
                var ch = chosen();
                d.el.querySelector('#fp-sel').textContent = 'Choose takes: ' + placeLabel(ch.loc, ch.path);
            }
            load(cur);
        });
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
        else if (rootTop() && c !== 'mkdir' && c !== 'download' && c !== 'info' && c !== 'paste' && c !== 'cpath' && c !== 'wget' && c !== 'dllists') return;          // the top of the system is protected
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
        else if (c === 'cpath') { if (t.length) copyPaths(t); }
        else if (c === 'wget') { if (cmdState().wget) wgetDlg(); }
        else if (c === 'dllists') { if (S.me && S.me.wget) dlListsDlg(false); }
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
    // who copied / moved items belong to (administrators): the logged-in user, the target folder's owner, or a user
    function ownerField(op) {
        if (!S.me.admin || !S.me.owners || !S.me.owners.length) return '';
        return '<label class="fbx-field"><span>Owner of the ' + (op === 'move' ? 'moved items' : 'copies') + '</span><select id="fbx-own-job" style="justify-self:start;min-width:240px">' +
            (op === 'move' ? '<option value=":keep">unchanged (as they are now)</option>' : '') +
            '<option value="' + esc(S.me.user) + '">as the logged-in user (' + esc(S.me.user) + ')</option>' +
            '<option value=":target">as the target folder\'s owner</option><option disabled>──────────</option>' +
            S.me.owners.map(function (u) { return '<option value="' + esc(u) + '">' + esc(u) + '</option>'; }).join('') + '</select></label>';
    }
    function ownerValue(m) {
        var o = m.querySelector('#fbx-own-job');
        return !o || o.value === ':keep' ? '' : o.value;
    }
    // copy / move with the conflicts asked first (unless a policy was chosen)
    function runCopyMove(op, src, names, dest, pol, owner) {
        var word = op === 'copy' ? 'Copy' : 'Move';
        var start = function (policy) { startJob({ op: op, loc: src.loc, path: src.path, names: names, dest_loc: dest.loc, dest_path: dest.path, policy: policy, owner: owner || '' }); };
        if (pol && pol !== 'ask') return start(pol);
        api('conflicts', { dest_loc: dest.loc, dest_path: dest.path, names: names }).then(function (r) {
            if (!r.ok) return alertBox(word, r.error);
            if (!r.conflicts.length) return start('skip');
            var l = r.conflicts.slice(0, 20).map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('');
            choosePolicy('Already there', (r.conflicts.length === 1 ? '"' + esc(r.conflicts[0]) + '" is' : r.conflicts.length + ' items are') + ' already in the destination:<ul>' + l + '</ul>')
                .then(function (p) { if (p) start(p); });
        });
    }
    // Dual: F5 / F6 go to the folder of the other panel, after a confirmation
    function copyMoveDual(op, names) {
        var o = st(other()), word = op === 'copy' ? 'Copy' : 'Move';
        if (!o.loc) return alertBox(word, 'The other panel has no folder open.');
        if (o.loc.access !== 'rw') return alertBox(word, 'You can only read "' + o.loc.label + '" (the other panel).');
        if (o.loc.kind === 'root' && !o.path) return alertBox(word, 'The top of the system (/) is protected. Open a folder in the other panel first.');
        var src = { loc: S.loc.id, path: S.path }, dest = { loc: o.loc.id, path: o.path };
        modal({ title: word + ' ' + (names.length === 1 ? '"' + names[0] + '"' : names.length + ' items') + '?',
            body: '<div class="fbx-field"><span>From</span><div>' + esc(placeLabel(src.loc, src.path)) + '</div><span>To</span><div><b>' + esc(placeLabel(dest.loc, dest.path)) + '</b></div></div>' +
                ownerField(op) + '<div class="fbx-hint">The NAS does it in the background; existing names are asked about.</div>',
            buttons: [{ label: 'Cancel', value: null }, { label: 'OK', cls: 'fbx-pri', value: 'go', action: function (m) { S.dualOwner = ownerValue(m); } }],
            onClose: function (v) { if (v === 'go') runCopyMove(op, src, names, dest, 'ask', S.dualOwner); } });
    }
    function applyDual() {
        $('fbx').classList.toggle('fbx-dual', S.dual);
        document.getElementById('fbx-panel-r').hidden = !S.dual;
        $('fbx-pmode').querySelectorAll('[data-pm]').forEach(function (b) { b.setAttribute('aria-pressed', String((b.getAttribute('data-pm') === 'dual') === S.dual)); });
        [0, 1].forEach(function (k) { var el = document.getElementById(k ? 'fbx-panel-r' : 'fbx-panel'); el.classList.toggle('fbx-act', S.dual && k === S.act); el.classList.toggle('fbx-in', !!S.dual && k !== S.act); });
    }
    // open panel i at its tab (or where the other panel is)
    function loadPanel(i) {
        return withPanel(i, function () {
            var o = st(i ? 0 : 1);
            var f0 = S.locs.filter(function (l) { return l.kind === 'share'; })[0] || S.locs[0];
            if (!S.tabs.length) { S.tabs = [{ loc: o.loc ? o.loc.id : f0.id, path: o.loc ? o.path : '', name: '', lock: '' }]; S.tab = 0; }
            var t = S.tabs[S.tab] || S.tabs[0];
            drawTabs();
            return go(t.loc, t.path, { nohist: true, quiet: true, start: true }).then(function (ok) {
                if (ok) return true;
                return withPanel(i, function () {
                    var f = S.locs.filter(function (l) { return l.kind === 'share'; })[0] || S.locs[0];
                    t.loc = f.id; t.path = '';
                    return go(f.id, '', { nohist: true, start: true });
                });
            });
        });
    }
    function setDual(on) {
        on = !!on;
        if (on === S.dual) return;
        S.dual = on;
        if (!on) setActive(0);
        applyDual();
        if (on) loadPanel(1).then(function () { renderAll(); });
        else renderAll();
        drawKeys();
        saveSettings();
        $('fbx-panel').focus({ preventScroll: true });
    }
    // Ctrl+Left / Ctrl+Right: the folder under the cursor (or this folder) in the left / right panel
    function showInOther(side) {
        var it = itemAt(S.cur), locId = S.loc.id, path = it && it.d ? (S.path ? S.path + '/' : '') + it.n : S.path;
        var target = side === S.act ? other() : side;
        withPanel(target, function () { go(locId, path); });
    }

    function copyMove(op, names) {
        if (S.dual) return copyMoveDual(op, names);
        var owner = '';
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
                ownerField(op) +
                '<div class="fbx-hint">The NAS does the ' + (op === 'copy' ? 'copying' : 'moving') + ', so it carries on if you close this page. Progress shows in the status bar.</div>',
            buttons: [{ label: 'Cancel', value: null }, { label: word, cls: 'fbx-pri', value: 'go', action: function (m) { pol = m.querySelector('#fbx-pol').value; owner = ownerValue(m); } }],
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
                runCopyMove(op, { loc: S.loc.id, path: S.path }, names, dest, pol, owner);
            }
        });
    }
    function startDownload(url) {
        var a = document.createElement('a');
        a.href = url;
        a.download = '';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }
    // one file downloads as it is; several, or a folder, as a tar - with a warning when it is over 2 GB
    function download(names) {
        if (!names.length) return;
        var url = dlUrl(names, false), one = names.length === 1 && S.items.some(function (x) { return x.n === names[0] && !x.d; });
        if (one) return startDownload(url);
        api('tar_size', { loc: S.loc.id, path: S.path, names: names }).then(function (r) {
            if (!r.ok) return alertBox('Download', r.error);
            if (r.size <= 2 * 1073741824 || !warnOn('bigtar')) return startDownload(url);
            modal({ title: 'A large download',
                body: '<div>The archive will be ' + (r.partial ? 'at least ' : '') + '<b>' + fmtSize(r.size, false) + '</b> (' + r.files + ' files' + (r.partial ? ' counted so far' : '') + ').</div>' +
                    '<div class="fbx-hint">It is made while it downloads, so nothing is stored on the NAS, but your computer needs that much free space, and it takes a while. You can stop it in the browser\'s downloads.</div>' +
                    '<label><input type="checkbox" id="fbx-never"> Don\'t ask again</label>',
                buttons: [{ label: 'Cancel', value: null }, { label: 'Download', cls: 'fbx-pri', action: function (m) { if (m.querySelector('#fbx-never').checked) warnOff('bigtar'); }, value: 1 }],
                onClose: function (v) { if (v) startDownload(url); } });
        });
    }

    // --- Download manager: download from a web address or a local AI model into this folder (its button, the menu,
    //     or Shift+click on Download), at once or added to a download list -------------------------------------
    function urlName(u) {
        var n = '';
        try { var x = new URL(u); n = decodeURIComponent(x.pathname.split('/').pop() || '') || (x.hostname ? 'index.html' : ''); } catch (e) {}
        return n.replace(/[\/\x00-\x1f]/g, '_').replace(/^\.+$/, '').slice(0, 200);
    }
    // Hugging Face's file formats, and what each is best for (the note at the bottom of the window)
    var FMTS = [['', 'any format', 'browsing all available models before choosing a runtime.'],
        ['gguf', 'GGUF', 'local LLM inference with llama.cpp-based tools. Often available in several quantizations, with support for splitting the model between GPU and system RAM.'],
        ['safetensors', 'safetensors', 'Hugging Face Transformers, many GPU inference engines, and image generation tools such as ComfyUI. The file extension alone tells you neither the precision nor the VRAM requirement.'],
        ['mlx', 'MLX', 'running models with MLX on an Apple Silicon Mac.'],
        ['onnx', 'ONNX', 'deployment with ONNX Runtime or another tool that explicitly asks for ONNX.']];
    // add: { name, onItem(spec, preview) } - the window adds one item to a download list being edited
    function wgetDlg(page, add) {
        var w = S.me.wget, loc = S.loc.id, path = S.path, f = S.lastWget || { nocert: false, agent: false, cont: false, timeout: '', tries: '', rate: '', policy: 'rename' };
        if (!w) return alertBox('Download manager', 'This NAS has no wget.');
        var named = false;
        var chk = function (id, on, label, hint, off) { return '<label' + (off ? ' style="color:#9aa5ac" title="Not in ' + esc(w.name) + '"' : '') + '><input type="checkbox" id="' + id + '"' + (on && !off ? ' checked' : '') + (off ? ' disabled' : '') + '> ' + label + (hint ? ' <span class="fbx-hint">' + hint + '</span>' : '') + '</label>'; };
        var pol = function (v, l) { return '<option value="' + v + '"' + (f.policy === v ? ' selected' : '') + '>' + l + '</option>'; };
        var opt = function (v, l) { return '<option value="' + esc(v) + '">' + esc(l) + '</option>'; };
        var pWget = '<div data-fp="wget" class="fbx-fpage">' +
                '<label class="fbx-field"><span>Web address</span><input type="text" id="fbx-w-url" placeholder="https://..." spellcheck="false" autocomplete="off" autofocus></label>' +
                '<label class="fbx-field"><span>Save as</span><input type="text" id="fbx-w-name" spellcheck="false" autocomplete="off"></label>' +
                '<label class="fbx-field"><span>If the name exists</span><select id="fbx-w-pol" style="justify-self:start">' + pol('rename', 'Keep both (rename the new one)') + pol('overwrite', 'Overwrite') + pol('skip', 'Skip') + '</select></label>' +
                '<div class="fbx-sec">Options</div>' +
                chk('fbx-w-cont', f.cont, 'Continue a partly downloaded file', '(-c: when the name exists, add the rest to it)') +
                chk('fbx-w-nocert', f.nocert, 'Do not check the server\'s certificate', '(--no-check-certificate)') +
                chk('fbx-w-agent', f.agent, 'Pretend to be a web browser', '(-U: some sites refuse wget)') +
                '<div class="fbx-field">' +
                '<span>Login</span><div class="fbx-row2"><input type="text" id="fbx-w-login" placeholder="user name (if the site asks)" autocomplete="off" spellcheck="false" data-lpignore="true">' +
                    '<input type="password" id="fbx-w-pass" placeholder="password" autocomplete="new-password" data-lpignore="true"></div>' +
                '<span>Extra header</span><input type="text" id="fbx-w-hdr" placeholder="for example  Cookie: session=abc  or  Referer: https://..." spellcheck="false">' +
                '<span>Timeout</span><div><input type="number" id="fbx-w-to" min="0" max="3600" value="' + esc(f.timeout) + '" style="width:6em"> seconds <span class="fbx-hint">(-T; empty: wget\'s own)</span></div>' +
                '<span>Retries</span><div><input type="number" id="fbx-w-tries" min="0" max="100" value="' + esc(f.tries) + '" style="width:6em"' + (w.gnu ? '' : ' disabled') + '> <span class="fbx-hint">(-t)' + (w.gnu ? '' : ' not in ' + esc(w.name)) + '</span></div>' +
                '<span>Speed limit</span><div><input type="text" id="fbx-w-rate" value="' + esc(f.rate) + '" placeholder="like 500k or 2m" style="width:11em"' + (w.gnu ? '' : ' disabled') + '> <span class="fbx-hint">(--limit-rate)' + (w.gnu ? '' : ' not in ' + esc(w.name)) + '</span></div>' +
                '</div>' +
                '<div class="fbx-hint">A login is sent as part of the address.</div></div>';
        var a = S.lastAi || { svc: 'hf', q: '', filter: 'gguf', sort: 'downloads', cap: '', osort: '', sub: true, reg: true, bkt: false };
        if (a.reg === undefined) { a.reg = true; a.bkt = false; }
        var pAi = '<div data-fp="ai" class="fbx-fpage fbx-off">' +
                '<div class="fbx-field"><span>From</span><div class="fbx-radios" id="ai-svc">' +
                    '<label><input type="radio" name="ai-svc" value="hf"' + (a.svc === 'hf' ? ' checked' : '') + '> Hugging Face</label>' +
                    '<label><input type="radio" name="ai-svc" value="ollama"' + (a.svc === 'ollama' ? ' checked' : '') + '> Ollama</label></div>' +
                '<span data-for="hf">Source</span><div data-for="hf" class="fbx-radios">' +
                    '<label title="Models (repositories) - searched by name"><input type="checkbox" id="ai-src-reg"' + (a.reg ? ' checked' : '') + '> Regular source</label>' +
                    '<label title="Storage buckets (huggingface.co/buckets/...) - by owner or address; often mirrors of models"><input type="checkbox" id="ai-src-bkt"' + (a.bkt ? ' checked' : '') + '> Bucket (mirror)</label></div>' +
                '<span>Search</span><div class="fbx-row2"><input type="text" id="ai-q" value="' + esc(a.q) + '" placeholder="a model\'s name, like qwen or llama (empty: the most popular)" spellcheck="false" style="flex:1">' +
                    '<span class="fbx-dd" data-for="hf"><button type="button" id="ai-filter" class="fbx-ddb" aria-haspopup="listbox" aria-expanded="false" title="The models\' file format"></button>' +
                        '<div class="fbx-ddl" id="ai-fmtlist" role="listbox" hidden>' + FMTS.map(function (f) { return '<div role="option" data-fv="' + f[0] + '">' + esc(f[1]) + '</div>'; }).join('') + '</div></span>' +
                    '<select id="ai-sort" data-for="hf">' + opt('downloads', 'most downloaded') + opt('likes', 'most liked') + opt('trendingScore', 'trending') + opt('lastModified', 'recently updated') + '</select>' +
                    '<select id="ai-cap" data-for="ollama">' + opt('', 'any kind') + opt('tools', 'tools') + opt('vision', 'vision') + opt('thinking', 'thinking') + opt('embedding', 'embedding') + '</select>' +
                    '<select id="ai-osort" data-for="ollama">' + opt('', 'popular') + opt('newest', 'newest') + '</select>' +
                    '<button type="button" class="fbx-btn" id="ai-go">Search</button></div>' +
                '<span>Model</span><select id="ai-model"><option value="">(search first)</option></select>' +
                '<span data-for="hf">Access token</span><div data-for="hf" class="fbx-row2"><input type="password" id="ai-token" placeholder="only for gated or private models (hf_...); not saved" autocomplete="new-password" data-lpignore="true" spellcheck="false" style="flex:1"></div>' +
                '<span data-for="ollama">Tag</span><div data-for="ollama" class="fbx-row2"><select id="ai-tag" style="flex:1"></select><span id="ai-msize" class="fbx-hint"></span></div>' +
                '</div>' +
                '<div data-for="hf" class="fbx-aifiles"><div class="fbx-row2" style="justify-content:space-between"><b>Files</b><span class="fbx-hint" id="ai-sel"></span></div>' +
                    '<div class="fbx-flist fbx-alist" id="ai-files" tabindex="0" role="grid"></div>' +
                    '<label><input type="checkbox" id="ai-sub"' + (a.sub ? ' checked' : '') + '> Into a folder named after the model (or bucket)</label></div>' +
                '<div data-for="ollama" class="fbx-hint">Saved the way Ollama keeps its models: <b>blobs</b> and <b>manifests</b> in the folder below. ' +
                    'Point Ollama there (OLLAMA_MODELS) to use them; models already there share their parts.</div>' +
                '</div>';
        var d = modal({ title: add ? 'Add an item to "' + add.name + '"' : 'Download manager', size: 'find',
            body: '<div class="fbx-ftabs" role="tablist"><button type="button" data-ft="wget" aria-pressed="true">wget</button><button type="button" data-ft="ai" aria-pressed="false">Local AI models</button></div>' +
                '<div class="fbx-fpages">' + pWget + pAi + '</div>' +
                '<div class="fbx-field"><span>Into</span><div>' + esc(placeLabel(loc, path)) + '</div></div>' +
                ownerField('copy').replace('Owner of the copies', 'Owner of the files') +
                '<div class="fbx-fmtnote" id="ai-fmtnote" aria-live="polite" hidden>' + svg('info', 16, '#0067a6') + '<span></span></div>' +
                '<div class="fbx-hint">The NAS downloads with ' + esc(w.name) + ', so it carries on if you close this page.' +
                    (add ? ' The item is added when you save the list.' : ' Add to list: collect downloads in a list that runs later or on a schedule (right-click on Download manager: the lists).') + '</div>' +
                '<div class="fbx-err" id="fbx-w-err"></div><div class="fbx-hint" id="fbx-w-ok" style="color:#1d6b33"></div>',
            buttons: add ? [{ label: 'Cancel', value: null }, { label: 'Add to "' + add.name + '"', cls: 'fbx-pri', action: function () { addItem(); return false; } }]
                : [{ label: 'Cancel', value: null }, { label: 'Add to list ▾', action: function (m) { listMenu(m.querySelector('[data-b="1"]')); return false; } },
                    { label: 'Download now', cls: 'fbx-pri', action: function (m) { return onPage() === 'ai' ? startAi(m) : startWget(m); } }],
            beforeClose: function () { return !fmtClose(); },          // Esc closes the format list first
            onClick: function (e) {
                var fo = e.target.closest('[data-fv]');
                if (fo) { fmtPick(fo.getAttribute('data-fv')); q('ai-filter').focus(); return; }
                if (e.target.closest('#ai-filter')) { if (q('ai-fmtlist').hidden) fmtOpen(); else fmtClose(); return; }
                fmtClose();
                var t = e.target.closest('[data-ft]');
                if (t) showPage(t.getAttribute('data-ft'));
                if (e.target.id === 'ai-go') search();
                var h = e.target.closest('[data-asort]');
                if (h) { var k = h.getAttribute('data-asort'); ai.sort = ai.sort.k === k ? { k: k, d: -ai.sort.d } : { k: k, d: k === 'size' ? -1 : 1 }; sortFiles(); drawFiles(); }
                var r = e.target.closest('[data-ai]');
                if (r) {
                    ai.cur = +r.getAttribute('data-ai');
                    if (e.target.closest('.fbx-tk') || e.target.type === 'checkbox') ai.files[ai.cur].on = !ai.files[ai.cur].on;
                    drawFiles();
                    d.el.querySelector('#ai-files').focus();
                }
                if (e.target.id === 'ai-all' || e.target.id === 'ai-none') { ai.files.forEach(function (x) { x.on = e.target.id === 'ai-all'; }); drawFiles(); }
            },
            onKey: function (e) {
                if (e.target.id === 'ai-filter') {
                    var l = q('ai-fmtlist'), cur = l.querySelector('.fbx-cur'), vals = FMTS.map(function (x) { return x[0]; });
                    var i = vals.indexOf(cur && !l.hidden ? cur.getAttribute('data-fv') : q('ai-filter').value);
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (l.hidden) { fmtOpen(); return; }
                        fmtHi(vals[Math.max(0, Math.min(vals.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1)))]);
                    } else if ((e.key === 'Enter' || e.key === ' ') && !l.hidden) { e.preventDefault(); fmtPick(vals[i]); }
                    return;
                }
                if (e.target.id === 'ai-q' && e.key === 'Enter') { e.preventDefault(); search(); return; }
                if (e.target.id !== 'ai-files' || !ai.files.length) return;
                var n = ai.files.length;
                if (e.key === 'ArrowDown') ai.cur = Math.min(n - 1, ai.cur + 1);
                else if (e.key === 'ArrowUp') ai.cur = Math.max(0, ai.cur - 1);
                else if (e.key === ' ' || e.key === 'Insert') { if (ai.cur < 0) ai.cur = 0; ai.files[ai.cur].on = !ai.files[ai.cur].on; if (e.key === 'Insert') ai.cur = Math.min(n - 1, ai.cur + 1); }
                else return;
                e.preventDefault();
                drawFiles();
            } });
        var m = d.el, q = function (id) { return m.querySelector('#' + id); }, err = q('fbx-w-err');
        var ai = { files: [], cur: -1, sort: { k: '', d: 1 }, models: [], searched: false };
        fmtPick(a.filter); q('ai-sort').value = a.sort; q('ai-cap').value = a.cap; q('ai-osort').value = a.osort;
        var u = q('fbx-w-url'), nm = q('fbx-w-name');
        u.addEventListener('input', function () { if (!named) nm.value = urlName(u.value.trim()); });
        nm.addEventListener('input', function () { named = nm.value !== ''; });
        function onPage() { return m.querySelector('[data-ft=ai]').getAttribute('aria-pressed') === 'true' ? 'ai' : 'wget'; }
        function showPage(k) {
            m.querySelectorAll('[data-ft]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-ft') === k)); });
            m.querySelectorAll('[data-fp]').forEach(function (p) { p.classList.toggle('fbx-off', p.getAttribute('data-fp') !== k); });
            err.textContent = '';
            noteState();
            if (k === 'ai') { if (!ai.searched) search(); q('ai-q').focus(); } else u.focus();
        }
        function svc() { return m.querySelector('input[name=ai-svc]:checked').value; }
        // the format list: a list of its own (a browser's drop-down does not say which line the mouse is on), with a
        // note about the format chosen - or the one under the mouse, or under the arrow keys while it is open
        function fmtNote(v) {
            var f = FMTS.filter(function (x) { return x[0] === v; })[0] || FMTS[0];
            q('ai-fmtnote').querySelector('span').innerHTML = '<b>' + esc(f[1]) + '</b> - best for: ' + esc(f[2]);
        }
        function fmtPick(v) {
            var f = FMTS.filter(function (x) { return x[0] === v; })[0] || FMTS[0], b = q('ai-filter');
            b.value = f[0];
            b.textContent = f[1];
            fmtNote(f[0]);
            fmtClose();
        }
        function fmtOpen() {
            var l = q('ai-fmtlist');
            l.hidden = false;
            q('ai-filter').setAttribute('aria-expanded', 'true');
            fmtHi(q('ai-filter').value);
        }
        function fmtClose() {
            var l = q('ai-fmtlist');
            if (l.hidden) return false;
            l.hidden = true;
            q('ai-filter').setAttribute('aria-expanded', 'false');
            fmtNote(q('ai-filter').value);
            return true;
        }
        function fmtHi(v) {
            q('ai-fmtlist').querySelectorAll('[data-fv]').forEach(function (o) { o.classList.toggle('fbx-cur', o.getAttribute('data-fv') === v); o.setAttribute('aria-selected', String(o.getAttribute('data-fv') === v)); });
            fmtNote(v);
        }
        q('ai-fmtlist').addEventListener('mouseover', function (e) { var o = e.target.closest('[data-fv]'); if (o) fmtHi(o.getAttribute('data-fv')); });
        q('ai-fmtlist').addEventListener('mouseleave', function () { fmtHi(q('ai-filter').value); });
        function noteState() { q('ai-fmtnote').hidden = onPage() !== 'ai' || svc() !== 'hf'; }
        function svcState() {
            noteState();
            var s = svc();
            m.querySelectorAll('[data-for]').forEach(function (x) { x.hidden = x.getAttribute('data-for') !== s; });
        }
        m.querySelectorAll('input[name=ai-svc]').forEach(function (r) { r.addEventListener('change', function () { svcState(); ai.models = []; ai.files = []; drawFiles(); search(); }); });
        // where to look on Hugging Face: models, buckets, or both (one at least)
        function srcState() {
            var reg = q('ai-src-reg').checked, bkt = q('ai-src-bkt').checked, s = svc();
            q('ai-q').placeholder = s !== 'hf' ? 'a model\'s name, like qwen or llama (empty: the most popular)'
                : !bkt ? 'a model\'s name, like qwen or llama (empty: the most popular)'
                : !reg ? 'an owner (their buckets are listed) or a bucket\'s address: huggingface.co/buckets/owner/name'
                : 'a model\'s name, an owner, or a bucket\'s address (huggingface.co/buckets/...)';
            m.querySelector('.fbx-dd[data-for=hf]').style.display = s === 'hf' && !reg ? 'none' : '';
            q('ai-sort').style.display = s === 'hf' && !reg ? 'none' : '';
        }
        ['ai-src-reg', 'ai-src-bkt'].forEach(function (id) {
            q(id).addEventListener('change', function () {
                // the only one ticked stays ticked
                if (!q('ai-src-reg').checked && !q('ai-src-bkt').checked) { q(id).checked = true; return; }
                srcState();
                if (svc() === 'hf') { ai.models = []; ai.files = []; drawFiles(); search(); }
            });
        });
        m.querySelectorAll('input[name=ai-svc]').forEach(function (r) { r.addEventListener('change', srcState); });
        srcState();
        q('ai-model').addEventListener('change', modelPicked);
        q('ai-tag').addEventListener('change', tagPicked);
        q('ai-token').addEventListener('change', function () { if (svc() === 'hf' && q('ai-model').value) modelPicked(); });
        svcState();
        drawFiles();
        function count(n) { return n >= 1e6 ? (n / 1e6).toFixed(1).replace(/\.0$/, '') + 'M' : n >= 1e3 ? Math.round(n / 1e3) + 'k' : String(n); }
        function search() {
            ai.searched = true;
            var s = svc(), sel = q('ai-model'), my = ai.seq = (ai.seq || 0) + 1;
            err.textContent = 'Searching...';
            sel.innerHTML = '<option value="">searching...</option>';
            var req = s === 'hf' ? { what: 'hf_search', q: q('ai-q').value.trim(), filter: q('ai-filter').value, sort: q('ai-sort').value, token: q('ai-token').value.trim(),
                models: q('ai-src-reg').checked ? 1 : 0, buckets: q('ai-src-bkt').checked ? 1 : 0 }
                : { what: 'ollama_search', q: q('ai-q').value.trim(), cap: q('ai-cap').value, sort: q('ai-osort').value };
            api('ai_query', req).then(function (r) {
                if (svc() !== s || my !== ai.seq) return;   // a newer search was started
                if (!r.ok) { err.textContent = r.error; sel.innerHTML = '<option value="">(nothing)</option>'; return; }
                err.textContent = r.note || (r.models.length ? '' : 'No model matches the search.');
                ai.models = r.models;
                var nb = r.models.filter(function (x) { return x.kind === 'bucket'; }).length, nm = r.models.length - nb;
                sel.innerHTML = r.models.length ? '<option value="">(' + [nm ? nm + ' model' + (nm > 1 ? 's' : '') : '', nb ? nb + ' bucket' + (nb > 1 ? 's' : '') : ''].filter(Boolean).join(', ') + ' - choose one)</option>' + r.models.map(function (x) {
                    if (x.kind === 'bucket') {
                        // a bucket: "bucket:owner/name[/folder]"
                        var v = 'bucket:' + x.id + (x.prefix ? '/' + x.prefix : '');
                        return '<option value="' + esc(v) + '">' + esc('[bucket] ' + x.id + (x.prefix ? ' › ' + x.prefix : '') + '  —  ' + fmtSize(x.size, false) + ' · ' + x.files + ' file' + (x.files === 1 ? '' : 's') + (x.private ? ' · private' : '')) + '</option>';
                    }
                    var info = s === 'hf' ? count(x.downloads) + ' downloads' + (x.task ? ' · ' + x.task : '') :
                        [x.sizes.join(', '), x.pulls ? x.pulls + ' pulls' : '', x.caps.join(', ')].filter(Boolean).join(' · ');
                    return '<option value="' + esc(x.id) + '" title="' + esc(x.desc || '') + '">' + esc(x.id + (info ? '  —  ' + info : '')) + '</option>';
                }).join('') : '<option value="">(nothing)</option>';
                if (r.models.length === 1 && nb === 1) { sel.selectedIndex = 1; modelPicked(); }
                ai.files = []; drawFiles();
                q('ai-tag').innerHTML = ''; q('ai-msize').textContent = '';
            });
        }
        // the chosen entry: a model's id, or a bucket's (with the folder its address named)
        function picked() {
            var v = q('ai-model').value, b = /^bucket:([^/]+\/[^/]+)(?:\/(.*))?$/.exec(v);
            return b ? { bucket: true, id: b[1], prefix: b[2] || '' } : { bucket: false, id: v, prefix: '' };
        }
        function modelPicked() {
            var id = q('ai-model').value, s = svc(), pk = picked();
            ai.files = []; drawFiles();
            q('ai-tag').innerHTML = ''; q('ai-msize').textContent = '';
            if (!id) return;
            err.textContent = 'Asking ' + (s === 'hf' ? 'Hugging Face' : 'Ollama') + '...';
            if (s === 'hf') {
                api('ai_query', pk.bucket ? { what: 'hf_bucket_files', id: pk.id, prefix: pk.prefix, token: q('ai-token').value.trim() }
                    : { what: 'hf_files', id: id, token: q('ai-token').value.trim() }).then(function (r) {
                    if (q('ai-model').value !== id) return;
                    if (!r.ok) { err.textContent = r.error; return; }
                    err.textContent = r.gated ? 'A gated model: accept its terms on huggingface.co and give an access token.'
                        : r.more ? 'A very large bucket: its first 20,000 files are shown. Name a folder of it (its address with /tree/<folder>) to see the rest.' : '';
                    ai.rev = r.sha;
                    var gguf = r.files.filter(function (x) { return /\.gguf$/i.test(x.path); }).length;
                    // a GGUF repository holds one model in many sizes: none ticked, so one can be chosen
                    ai.files = r.files.map(function (x) { return { path: x.path, size: x.size, on: gguf < 2 || !/\.gguf$/i.test(x.path) }; });
                    ai.cur = -1;
                    sortFiles(); drawFiles();
                });
            } else {
                api('ai_query', { what: 'ollama_tags', id: id }).then(function (r) {
                    if (q('ai-model').value !== id) return;
                    if (!r.ok) { err.textContent = r.error; return; }
                    err.textContent = '';
                    var tags = r.tags.length ? r.tags : [{ tag: 'latest', size: '' }];
                    q('ai-tag').innerHTML = tags.map(function (t) { return '<option value="' + esc(t.tag) + '"' + (t.tag === 'latest' ? ' selected' : '') + '>' + esc(t.tag + (t.size ? '  —  ' + t.size : '')) + '</option>'; }).join('');
                    tagPicked();
                });
            }
        }
        function tagPicked() {
            var id = q('ai-model').value, tag = q('ai-tag').value;
            q('ai-msize').textContent = 'checking...';
            ai.osize = 0;
            api('ai_query', { what: 'ollama_manifest', id: id, tag: tag }).then(function (r) {
                if (q('ai-tag').value !== tag) return;
                ai.osize = r.ok ? r.size : 0;
                q('ai-msize').textContent = r.ok ? fmtSize(r.size, false) + ' in ' + r.parts + ' parts' : r.error;
            });
        }
        function sortFiles() {
            var k = ai.sort.k, dd = ai.sort.d;
            if (!k) return;
            ai.files.sort(function (x, y) {
                var a1 = k === 'size' ? x.size : k === 'on' ? (x.on ? 0 : 1) : x.path.toLowerCase(), b1 = k === 'size' ? y.size : k === 'on' ? (y.on ? 0 : 1) : y.path.toLowerCase();
                return (a1 < b1 ? -1 : a1 > b1 ? 1 : 0) * dd;
            });
        }
        function drawFiles() {
            var box = q('ai-files'), on = ai.files.filter(function (x) { return x.on; });
            var arrow = function (k) { return ai.sort.k === k ? (ai.sort.d > 0 ? ' ▲' : ' ▼') : ''; };
            box.innerHTML = '<div class="fbx-arow fbx-ahead"><button type="button" class="fbx-tk" data-asort="on" title="Sort by ticked">✓' + arrow('on') + '</button>' +
                '<button type="button" data-asort="path">Name' + arrow('path') + '</button><button type="button" data-asort="size" class="fbx-r">Size' + arrow('size') + '</button></div>' +
                (ai.files.length ? ai.files.map(function (x, i) {
                    return '<div class="fbx-arow' + (i === ai.cur ? ' fbx-cur' : '') + (x.on ? ' fbx-tick' : '') + '" data-ai="' + i + '"><span class="fbx-tk"><input type="checkbox" tabindex="-1"' + (x.on ? ' checked' : '') + '></span>' +
                        '<span>' + esc(x.path) + '</span><span class="fbx-r">' + fmtSize(x.size, false) + '</span></div>';
                }).join('') : '<div class="fbx-empty">' + (q('ai-model').value ? '' : 'Choose a model to see its files.') + '</div>');
            var c = box.querySelector('.fbx-cur');
            if (c) { if (c.offsetTop - 28 < box.scrollTop) box.scrollTop = c.offsetTop - 28; else if (c.offsetTop + c.offsetHeight > box.scrollTop + box.clientHeight) box.scrollTop = c.offsetTop + c.offsetHeight - box.clientHeight; }
            q('ai-sel').innerHTML = ai.files.length ? on.length + ' of ' + ai.files.length + ' ticked · ' + fmtSize(on.reduce(function (s, x) { return s + x.size; }, 0), false) +
                ' · <button type="button" class="fbx-lnk" id="ai-all">all</button> <button type="button" class="fbx-lnk" id="ai-none">none</button>' : '';
        }
        // the request for wget or for a model, checked here first; null (with the reason shown) when it is not complete
        function buildWget() {
            var url = u.value.trim(), name = nm.value.trim();
            if (!/^(https?|ftp):\/\/\S+$/i.test(url)) { err.textContent = 'Give a web address that starts with http://, https:// or ftp://.'; return null; }
            var ne = nameCheck(name);
            if (ne) { err.textContent = ne; return null; }
            f = { nocert: q('fbx-w-nocert').checked, agent: q('fbx-w-agent').checked, cont: q('fbx-w-cont').checked, timeout: q('fbx-w-to').value, tries: q('fbx-w-tries').value,
                rate: q('fbx-w-rate').value.trim(), policy: q('fbx-w-pol').value };
            S.lastWget = f;
            var req = { loc: loc, path: path, url: url, name: name, policy: f.policy, cont: f.cont, nocert: f.nocert, agent: f.agent, login: q('fbx-w-login').value,
                password: q('fbx-w-pass').value, header: q('fbx-w-hdr').value.trim(), timeout: f.timeout, tries: f.tries, rate: f.rate, owner: ownerValue(m) };
            return { kind: 'wget', req: req, label: name };
        }
        function startWget() {
            var b = buildWget();
            if (!b) return false;
            err.textContent = 'Starting...';
            api('wget', b.req).then(function (r) {
                if (!r.ok) { err.textContent = r.error; return; }
                d.close(1);
                wgetProgress(r.id, b.label);
            });
            return false;
        }
        function buildAi() {
            var s = svc(), id = q('ai-model').value;
            if (!id) { err.textContent = 'Choose a model.'; return null; }
            S.lastAi = { svc: s, q: q('ai-q').value.trim(), filter: q('ai-filter').value, sort: q('ai-sort').value, cap: q('ai-cap').value, osort: q('ai-osort').value, sub: q('ai-sub').checked,
                reg: q('ai-src-reg').checked, bkt: q('ai-src-bkt').checked };
            var pk = s === 'hf' ? picked() : { bucket: false, id: id, prefix: '' };
            var req = { service: s, id: pk.id, loc: loc, path: path, owner: ownerValue(m) };
            if (pk.bucket) { req.bucket = 1; req.prefix = pk.prefix; }
            if (s === 'hf') {
                var on = ai.files.filter(function (x) { return x.on; });
                if (!on.length) { err.textContent = 'Tick the files to download.'; return null; }
                req.files = on.map(function (x) { return { path: x.path, size: x.size }; });
                req.sub = q('ai-sub').checked;
                req.token = q('ai-token').value.trim();
                req.rev = ai.rev || '';
            } else {
                req.tag = q('ai-tag').value || 'latest';
                req.size = ai.osize || 0;
            }
            return { kind: 'ai', req: req, label: s === 'hf' ? (pk.bucket ? 'bucket ' : '') + pk.id : id + ':' + req.tag };
        }
        function startAi() {
            var b = buildAi();
            if (!b) return false;
            err.textContent = 'Starting...';
            api('ai_start', b.req).then(function (r) {
                if (!r.ok) { err.textContent = r.error; return; }
                d.close(1);
                wgetProgress(r.id, b.label);
            });
            return false;
        }
        function spec() { err.textContent = ''; q('fbx-w-ok').textContent = ''; return onPage() === 'ai' ? buildAi() : buildWget(); }
        // Add to list: a new list, one of the lists (by name), or the lists themselves
        function listMenu(btn) {
            var b = spec();
            if (!b) return;
            api('dl_lists').then(function (r) {
                if (!r.ok) { err.textContent = r.error; return; }
                var rc = btn.getBoundingClientRect(), item = { kind: b.kind, req: b.req };
                var lists = r.lists.slice().sort(function (x, y) { return x.name.toLowerCase() < y.name.toLowerCase() ? -1 : 1; });
                menuShow([
                    { label: 'New list...', icon: 'plus', run: function () {
                        prompt('New download list', 'Name', '', 'Create', listNameCheck).then(function (n) {
                            if (!n) return;
                            api('dl_add', { item: item, newName: n, tz: tzName() }).then(function (r2) {
                                if (!r2.ok) { err.textContent = r2.error; return; }
                                q('fbx-w-ok').textContent = 'Added to the new list "' + r2.name + '".';
                                dlBadgePoll();
                                dlListsDlg(true, r2.id);
                            });
                        });
                    } },
                    { label: 'Add to existing list', icon: 'list', disabled: !lists.length, sub: lists.map(function (l) {
                        return { label: l.name, icon: 'blank', run: function () {
                            api('dl_add', { item: item, list: l.id }).then(function (r2) {
                                if (!r2.ok) { err.textContent = r2.error; return; }
                                q('fbx-w-ok').textContent = 'Added to "' + r2.name + '".';
                                dlBadgePoll();
                            });
                        } };
                    }) },
                    '-',
                    { label: 'Edit lists...', icon: 'pencil', run: function () { dlListsDlg(true); } }
                ], rc.left, rc.bottom + 2);
            });
        }
        function addItem() {
            var b = spec();
            if (!b) return;
            err.textContent = 'Checking...';
            api('dl_check_item', { item: { kind: b.kind, req: b.req } }).then(function (r) {
                if (!r.ok) { err.textContent = r.error; return; }
                add.onItem({ kind: b.kind, req: b.req }, r.item);
                d.close(1);
            });
        }
        if (page === 'ai') showPage('ai');
    }
    // --- download lists (dllists.php): downloads collected in lists that run on the NAS, now or on a schedule ---
    var DLST = { wait: 'Not started', sch: 'Scheduled', run: 'In progress', pause: 'Paused', stop: 'Stopped', ok: 'Finished', err: 'Finished with errors', pausing: 'Pausing...', stopping: 'Stopping...' };
    var DLPILL = { wait: 'wait', sch: 'sch', run: 'run', pause: 'pause', stop: 'pause', ok: 'ok', err: 'err', pausing: 'pause', stopping: 'pause', 'new': 'sch' };
    function dlPill(k, text) { return '<span class="fbx-pill fbx-p-' + (DLPILL[k] || 'wait') + '">' + esc(text || DLST[k] || k) + '</span>'; }
    function dlItemState(it, listState) {
        var pct = it.size > 0 && it.done > 0 ? ' ' + Math.min(99, Math.floor(it.done * 100 / it.size)) + '%' : '';
        if (it.state === 'run') return dlPill('run', (it.size > 0 ? Math.min(99, Math.floor(it.done * 100 / it.size)) + '%' : fmtSize(it.done, false)) + (it.speed > 0 ? ' · ' + fmtSize(it.speed, false) + '/s' : ''));
        if (it.state === 'wait') return dlPill('wait', listState === 'run' ? 'Waiting' : 'Not started');
        if (it.state === 'err') return dlPill('err', 'Failed');
        if (it.state === 'ok') return dlPill('ok', 'Finished');
        return dlPill(it.state, (it.state === 'pause' ? 'Paused' : 'Stopped') + pct);
    }
    function tzName() { try { return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) { return 'UTC'; } }
    function localDT(t) { var d = new Date(t * 1000); return d.getFullYear() + '-' + p2(d.getMonth() + 1) + '-' + p2(d.getDate()) + 'T' + p2(d.getHours()) + ':' + p2(d.getMinutes()); }
    function listNameCheck(v) { return !v ? 'Enter a name.' : v.length > 100 ? 'At most 100 characters.' : /[\x00-\x1f]/.test(v) ? 'No control characters.' : ''; }
    function dlSort(rows, s, val) {
        if (!s.k) return rows;
        return rows.sort(function (a, b) { var x = val(a, s.k), y = val(b, s.k); return (x < y ? -1 : x > y ? 1 : 0) * s.d; });
    }
    function dlArrow(s, k) { return s.k === k ? (s.d > 0 ? ' ▲' : ' ▼') : ''; }
    function dlScroll(box) {
        var c = box.querySelector('.fbx-cur');
        if (!c) return;
        if (c.offsetTop - 28 < box.scrollTop) box.scrollTop = c.offsetTop - 28;
        else if (c.offsetTop + c.offsetHeight > box.scrollTop + box.clientHeight) box.scrollTop = c.offsetTop + c.offsetHeight - box.clientHeight;
    }
    // the badge on the Download manager button: "7/8 (1,5,1)" - 7 of 8 lists done (1 stopped, 5 finished, 1 failed);
    // the button's tooltip says the same in words
    var dlBadgeT = 0;
    function dlBadge(c) {
        var b = $('fbx-wgetb'), el = $('fbx-dlbadge');
        if (!b || !el) return;
        var tip = 'Download manager: download from a URL (wget) or a local AI model (Hugging Face, Ollama) into this folder, at once or ' +
            'added to a download list (also Shift+click on Download). Right-click: the download lists.';
        if (!c || !c.total) { el.hidden = true; b.title = tip; return; }
        var done = c.stop + c.ok + c.err;
        el.innerHTML = done + '/' + c.total + ' (<span class="fbx-b-stop">' + c.stop + '</span>,<span class="fbx-b-ok">' + c.ok + '</span>,<span class="fbx-b-err">' + c.err + '</span>)';
        el.hidden = false;
        b.title = tip + '\n\nDownload lists: ' + c.total + ' in total, ' + done + ' done - ' + c.stop + ' stopped, ' + c.ok + ' finished, ' + c.err + ' failed' +
            (c.total - done ? '; ' + (c.total - done) + ' not done yet (' + [c.run ? c.run + ' running' : '', c.pause ? c.pause + ' paused' : '',
                c.sch ? c.sch + ' scheduled' : '', c.wait ? c.wait + ' not started' : ''].filter(Boolean).join(', ') + ')' : '') + '.';
    }
    function dlBadgeCount(lists) {
        var c = { total: lists.length, stop: 0, ok: 0, err: 0, run: 0, pause: 0, sch: 0, wait: 0 };
        lists.forEach(function (l) {
            var k = l.state === 'pausing' || l.state === 'stopping' ? 'run' : l.state;
            if (c[k] !== undefined && k !== 'total') c[k]++;
        });
        return c;
    }
    // asked every 30 seconds (10 while a list runs), without keeping the sign-in or the dashboard's login alive
    var dlBadgeSeq = 0;
    function dlBadgePoll() {
        clearTimeout(dlBadgeT);
        var my = ++dlBadgeSeq;
        if (!S.me || !S.me.wget || document.hidden) { dlBadgeT = setTimeout(dlBadgePoll, 30000); return; }
        api('dl_counts').then(function (r) {
            if (my !== dlBadgeSeq) return;
            if (r.ok) dlBadge(r.counts);
            dlBadgeT = setTimeout(dlBadgePoll, r.ok && (r.counts.run || r.counts.pause) ? 10000 : 30000);
        });
    }
    // the lists: Start now / Resume, Pause, Stop, Edit, Delete; a double-click on a name or a start time changes it there.
    // fromUrl: opened from the Download manager window (then items are added there, not in the editor).
    function dlListsDlg(fromUrl, editId) {
        var st = { lists: [], cur: '', icur: '', ticked: {}, sort: { k: 'name', d: 1 }, isort: { k: '', d: 1 }, edit: null, closed: false, t: 0, first: true };
        var tb = function (id, label) { return '<button type="button" class="fbx-btn" id="' + id + '">' + label + '</button>'; };
        var d = modal({ title: 'Download lists', size: 'find', resizable: true, enter: false,
            headExtra: '<span class="fbx-hint" style="margin-right:10px">' + (fromUrl ? 'from the Download manager' : 'they run on the NAS, also with this page closed') + '</span>',
            body: '<div class="fbx-dtool">' + tb('dl-new', 'New...') + tb('dl-start', 'Start now') + tb('dl-pause', 'Pause') + tb('dl-stop', 'Stop') + tb('dl-edit', 'Edit...') + tb('dl-del', 'Delete') + tb('dl-log', 'Log...') + '</div>' +
                '<div class="fbx-flist fbx-dlists" id="dl-lists" tabindex="0" role="grid"></div>' +
                '<div class="fbx-row2" style="justify-content:space-between"><b id="dl-ihead">Items</b><span class="fbx-hint" id="dl-isum"></span></div>' +
                '<div class="fbx-flist fbx-ditems" id="dl-items" tabindex="0" role="grid"></div>' +
                '<div class="fbx-hint" id="dl-note"></div><div class="fbx-err" id="dl-err"></div>',
            buttons: [{ label: 'Close', cls: 'fbx-pri', value: null }],
            beforeClose: function () { if (st.edit) { st.edit = null; draw(); q('dl-lists').focus(); return false; } return true; },
            onClick: onClick, onKey: onKey,
            onClose: function () { st.closed = true; clearTimeout(st.t); } });
        var m = d.el, q = function (id) { return m.querySelector('#' + id); };
        q('dl-lists').addEventListener('dblclick', function (e) {
            var c = e.target.closest('[data-c]'), r = e.target.closest('[data-lid]');
            if (!c || !r) return;
            st.cur = r.getAttribute('data-lid');
            st.edit = { id: st.cur, col: c.getAttribute('data-c') };
            draw();
        });
        // an item: double-click opens its window (read only while it downloads); right-click: its menu
        q('dl-items').addEventListener('dblclick', function (e) {
            var r = e.target.closest('[data-iid]');
            if (r) { st.icur = r.getAttribute('data-iid'); markItem(); itemWin(); }
        });
        q('dl-items').addEventListener('contextmenu', function (e) {
            var r = e.target.closest('[data-iid]');
            if (!r) return;
            e.preventDefault();
            st.icur = r.getAttribute('data-iid');
            markItem();
            itemMenu(e.clientX, e.clientY);
        });
        function curItem() { var l = byId(st.cur); if (!l) return null; for (var i = 0; i < l.items.length; i++) if (l.items[i].id === st.icur) return l.items[i]; return null; }
        function itemWin() { var l = byId(st.cur), it = curItem(); if (l && it) dlItemDlg(l.id, it.id, function (saved) { if (saved) load(); }); }
        function itemMenu(x, y) {
            var l = byId(st.cur), it = curItem();
            if (!l || !it) return;
            var ro = it.state === 'run' || l.moving;
            menuShow([
                { label: ro ? 'View details' : 'Edit...', icon: ro ? 'eye' : 'pencil', run: itemWin },
                { label: 'Current progress', icon: 'list', run: function () { dlProgressDlg(l.id, it.id); } },
                '-',
                { label: 'Log of the list...', icon: 'info', run: function () { dlLogDlg(l.id); } }
            ], x, y);
        }
        function markItem() {
            q('dl-items').querySelectorAll('[data-iid]').forEach(function (r) { r.classList.toggle('fbx-cur', r.getAttribute('data-iid') === st.icur); });
        }
        function byId(id) { for (var i = 0; i < st.lists.length; i++) if (st.lists[i].id === id) return st.lists[i]; return null; }
        function load() {
            clearTimeout(st.t);
            var my = st.seq = (st.seq || 0) + 1;
            api('dl_lists', { passive: 1 }).then(function (r) {
                if (st.closed || my !== st.seq) return;
                if (!r.ok) q('dl-err').textContent = r.error;
                else {
                    st.lists = r.lists;
                    dlBadge(dlBadgeCount(r.lists));
                    if (st.first && editId) st.cur = editId;
                    if (!byId(st.cur)) st.cur = st.lists.length ? view()[0].id : '';
                    Object.keys(st.ticked).forEach(function (k) { if (!byId(k)) delete st.ticked[k]; });
                    if (!st.edit) draw();
                    if (st.first && editId && byId(editId)) edit(byId(editId));
                    st.first = false;
                }
                var busy = st.lists.some(function (l) { return ['run', 'pausing', 'stopping'].indexOf(l.state) >= 0 || l.moving; });
                st.t = setTimeout(load, !r.ok ? 20000 : busy ? 3000 : 6000);
                if (r.ok && q('dl-err').textContent && /busy|refusing/.test(q('dl-err').textContent)) q('dl-err').textContent = '';
            });
        }
        function view() {
            return dlSort(st.lists.slice(), st.sort, function (l, k) {
                return k === 'tick' ? (st.ticked[l.id] ? 0 : 1) : k === 'next' ? (l.next || 9e15) : k === 'state' ? (DLST[l.state] || '') : k === 'n' ? l.items.length : l.name.toLowerCase();
            });
        }
        function whenText(l) { return l.sched.type === 'none' ? 'Not set' : l.next ? fmtDate(l.next) + (l.sched.type !== 'once' || l.sched.rep.on ? ' ↻' : '') : 'No more starts'; }
        function draw() {
            var rows = view(), box = q('dl-lists');
            var cols = [['tick', '✓'], ['name', 'Name'], ['next', 'Scheduled to start'], ['state', 'State'], ['n', 'Items']];
            box.innerHTML = '<div class="fbx-drow fbx-ahead">' + cols.map(function (c) {
                return '<button type="button" data-lsort="' + c[0] + '"' + (c[0] === 'tick' ? ' class="fbx-tk" title="Sort by ticked"' : c[0] === 'n' ? ' class="fbx-r"' : '') + '>' + c[1] + dlArrow(st.sort, c[0]) + '</button>';
            }).join('') + '</div>' + (rows.length ? rows.map(function (l) {
                var ed = st.edit && st.edit.id === l.id ? st.edit.col : '';
                return '<div class="fbx-drow' + (l.id === st.cur ? ' fbx-cur' : '') + (st.ticked[l.id] ? ' fbx-tick' : '') + '" data-lid="' + l.id + '">' +
                    '<span class="fbx-tk"><input type="checkbox" tabindex="-1"' + (st.ticked[l.id] ? ' checked' : '') + '></span>' +
                    (ed === 'name' ? '<span><input type="text" id="dl-inl" maxlength="100" value="' + esc(l.name) + '"></span>' : '<span data-c="name" title="' + esc(l.name) + ' (double-click: rename)">' + esc(l.name) + '</span>') +
                    (ed === 'when' ? '<span><input type="datetime-local" id="dl-inl" value="' + (l.next ? localDT(l.next) : l.sched.start || '') + '" title="Empty: Not set"></span>'
                        : '<span data-c="when" title="Double-click: change the start' + (l.sched.type !== 'none' && l.sched.type !== 'once' ? ' (the schedule repeats from it)' : '') + '">' + esc(whenText(l)) + '</span>') +
                    '<span title="' + esc(l.note || '') + '">' + dlPill(l.state) + (l.moving ? ' <span class="fbx-hint">moving files</span>' : '') + '</span>' +
                    '<span class="fbx-r">' + l.items.length + '</span></div>';
            }).join('') : '<div class="fbx-empty">No lists yet: make one with New, or with Add to list in the Download manager.</div>');
            dlScroll(box);
            var inl = q('dl-inl');
            if (inl) {
                inl.focus();
                if (inl.type === 'text') inl.select();
                inl.addEventListener('blur', function () { commit(); });
            }
            drawItems();
            drawTools();
        }
        function drawItems() {
            var l = byId(st.cur), box = q('dl-items');
            q('dl-ihead').textContent = l ? 'Items of "' + l.name + '"' : 'Items';
            if (!l) { box.innerHTML = ''; q('dl-isum').textContent = ''; q('dl-note').textContent = ''; return; }
            var cols = [['n', '#'], ['label', 'Item'], ['target', 'Target folder'], ['size', 'Size'], ['state', 'State']];
            var its = dlSort(l.items.map(function (it, i) { return { it: it, n: i + 1 }; }), st.isort, function (x, k) {
                return k === 'n' ? x.n : k === 'size' ? x.it.size : k === 'state' ? x.it.state : k === 'target' ? placeLabel(x.it.loc, x.it.path).toLowerCase() : x.it.label.toLowerCase();
            });
            box.innerHTML = '<div class="fbx-irow fbx-ahead">' + cols.map(function (c) {
                return '<button type="button" data-isort="' + c[0] + '"' + (c[0] === 'n' || c[0] === 'size' ? ' class="fbx-r"' : '') + '>' + c[1] + dlArrow(st.isort, c[0]) + '</button>';
            }).join('') + '</div>' + (its.length ? its.map(function (x) {
                var it = x.it;
                return '<div class="fbx-irow' + (it.id === st.icur ? ' fbx-cur' : '') + '" data-iid="' + it.id + '" title="' + esc((it.url || it.label) + '\nDouble-click: ' + (it.state === 'run' ? 'its details (read only while it downloads)' : 'change it') + ' · right-click: more') + '">' +
                    '<span class="fbx-r">' + x.n + '</span><span>' + esc(it.label) + (it.files > 1 ? ' <span class="fbx-hint">(' + it.files + ' files)</span>' : '') + '</span>' +
                    '<span title="' + esc(placeLabel(it.loc, it.path)) + '">' + esc(placeLabel(it.loc, it.path)) + '</span><span class="fbx-r">' + (it.size > 0 ? fmtSize(it.size, false) : '?') + '</span>' +
                    '<span title="' + esc(it.err || '') + '">' + dlItemState(it, l.state) + (it.err ? ' ' + esc(it.err) : '') + '</span></div>';
            }).join('') : '<div class="fbx-empty">No items: add them in the Download manager (Add to list), or with Edit.</div>');
            var fin = l.items.filter(function (it) { return it.state === 'ok'; }).length;
            q('dl-isum').textContent = l.items.length ? fin + ' of ' + l.items.length + ' finished' : '';
            var n = [];
            if (l.note) n.push(l.note);
            if (l.moving) n.push('Moving the downloaded files to their new folder...');
            if (l.retryAt) n.push('The failed items are tried again at ' + fmtDate(l.retryAt) + '.');
            if (l.ended && ['ok', 'err', 'stop', 'pause'].indexOf(l.state) >= 0) n.push('Last run ended ' + fmtDate(l.ended) + '.');
            q('dl-note').textContent = n.join(' ');
        }
        function targets() {
            var t = st.lists.filter(function (l) { return st.ticked[l.id]; });
            return t.length ? t : byId(st.cur) ? [byId(st.cur)] : [];
        }
        function drawTools() {
            var t = targets();
            var can = {
                start: t.some(function (l) { return l.items.length && !l.moving && ['run', 'pausing', 'stopping'].indexOf(l.state) < 0; }),
                pause: t.some(function (l) { return l.state === 'run'; }),
                stop: t.some(function (l) { return l.state === 'run' || l.state === 'pause'; }),
                edit: !!byId(st.cur), del: t.length > 0, log: !!byId(st.cur) };
            q('dl-start').textContent = t.length && t.every(function (l) { return l.state === 'pause'; }) ? 'Resume' : 'Start now';
            ['start', 'pause', 'stop', 'edit', 'del', 'log'].forEach(function (k) { q('dl-' + k).disabled = !can[k]; });
        }
        function toggle(id) { if (st.ticked[id]) delete st.ticked[id]; else st.ticked[id] = 1; }
        // the highlighted and ticked rows, without drawing the list again (so a double-click still finds its row)
        function mark() {
            var box = q('dl-lists');
            box.querySelectorAll('[data-lid]').forEach(function (r) {
                var id = r.getAttribute('data-lid');
                r.classList.toggle('fbx-cur', id === st.cur);
                r.classList.toggle('fbx-tick', !!st.ticked[id]);
                r.querySelector('.fbx-tk input').checked = !!st.ticked[id];
            });
            dlScroll(box);
            drawItems();
            drawTools();
        }
        // a name or a start changed in the list itself
        function commit() {
            var e = st.edit, inl = q('dl-inl');
            st.edit = null;
            if (!e || !inl) return;
            var v = inl.value.trim(), l = byId(e.id), req = { id: e.id };
            if (!l) { draw(); return; }
            if (e.col === 'name') {
                if (!v || v === l.name) { draw(); return; }
                var ne = listNameCheck(v);
                if (ne) { draw(); alertBox('Rename', ne); return; }
                req.name = l.name = v;
            } else {
                var sc = JSON.parse(JSON.stringify(l.sched));
                if (v === (l.next ? localDT(l.next) : '')) { draw(); return; }
                if (!v) sc.type = 'none';
                else { if (sc.type === 'none') sc.type = 'once'; sc.start = v; }
                sc.tz = tzName();
                req.sched = sc;
            }
            draw();
            api('dl_save', req).then(function (r) { if (!r.ok) alertBox('Download lists', r.error); load(); });
        }
        function edit(l) {
            dlEditDlg(l, fromUrl, function (saved) { if (saved) st.cur = saved.id; load(); });
        }
        function act(k) {
            var t = targets(), ids = t.map(function (l) { return l.id; });
            q('dl-err').textContent = '';
            if (k === 'new') {
                prompt('New download list', 'Name', '', 'Create', listNameCheck).then(function (n) {
                    if (!n) return;
                    api('dl_save', { name: n, sched: { type: 'none', tz: tzName() } }).then(function (r) {
                        if (!r.ok) { q('dl-err').textContent = r.error; return; }
                        st.lists.push(r.list);
                        st.cur = r.list.id;
                        draw();
                        edit(r.list);
                    });
                });
            } else if (k === 'edit') { if (byId(st.cur)) edit(byId(st.cur)); }
            else if (k === 'log') { if (byId(st.cur)) dlLogDlg(st.cur); }
            else if (k === 'del') {
                if (!t.length) return;
                modal({ title: 'Delete', body: '<div>Delete ' + (t.length === 1 ? 'the list "' + esc(t[0].name) + '"' : t.length + ' lists') + '?</div>' +
                    '<div class="fbx-hint">What was downloaded stays; partly downloaded files are removed.</div>',
                    buttons: [{ label: 'Cancel', value: null }, { label: 'Delete', cls: 'fbx-danger', value: 1 }],
                    onClose: function (v) {
                        if (!v) return;
                        api('dl_delete', { ids: ids }).then(function (r) {
                            if (!r.ok || r.message) q('dl-err').textContent = r.ok ? r.message : r.error;
                            st.ticked = {};
                            load();
                        });
                    } });
            } else {
                api('dl_cmd', { cmd: k, ids: ids }).then(function (r) {
                    q('dl-err').textContent = r.ok ? r.message || '' : r.error;
                    load();
                    pollJobs(true);
                });
            }
        }
        function onClick(e) {
            var b = e.target.closest('button[id^="dl-"]');
            if (b) { if (!b.disabled) act(b.id.slice(3)); return; }
            var h = e.target.closest('[data-lsort]');
            if (h) { var k = h.getAttribute('data-lsort'); st.sort = st.sort.k === k ? { k: k, d: -st.sort.d } : { k: k, d: 1 }; draw(); return; }
            var ih = e.target.closest('[data-isort]');
            if (ih) { var k2 = ih.getAttribute('data-isort'); st.isort = st.isort.k === k2 ? { k: k2, d: -st.isort.d } : { k: k2, d: 1 }; drawItems(); return; }
            var ir = e.target.closest('[data-iid]');
            if (ir) { st.icur = ir.getAttribute('data-iid'); markItem(); q('dl-items').focus(); return; }
            var r = e.target.closest('[data-lid]');
            if (r && !e.target.closest('#dl-inl')) {
                var id = r.getAttribute('data-lid');
                if (e.target.closest('.fbx-tk')) toggle(id);
                st.cur = id;
                if (!st.edit) { mark(); q('dl-lists').focus(); }
            }
        }
        function onKey(e) {
            if (e.target.id === 'dl-inl') {
                if (e.key === 'Enter') { e.preventDefault(); commit(); q('dl-lists').focus(); }
                return;
            }
            if (e.target.id === 'dl-items') { itemKey(e); return; }
            if (e.target.id !== 'dl-lists') return;
            var rows = view(), i = -1, k = e.key;
            rows.forEach(function (l, j) { if (l.id === st.cur) i = j; });
            if (k === 'ArrowDown') i = Math.min(rows.length - 1, i + 1);
            else if (k === 'ArrowUp') i = Math.max(0, i - 1);
            else if (k === 'Home') i = 0;
            else if (k === 'End') i = rows.length - 1;
            else if (k === ' ' || k === 'Insert') { if (st.cur) toggle(st.cur); if (k === 'Insert') i = Math.min(rows.length - 1, i + 1); }
            else if (k === 'Enter') { e.preventDefault(); act('edit'); return; }
            else if (k === 'F2') { e.preventDefault(); if (st.cur) { st.edit = { id: st.cur, col: 'name' }; draw(); } return; }
            else if (k === 'Delete') { e.preventDefault(); act('del'); return; }
            else return;
            e.preventDefault();
            if (rows[i]) st.cur = rows[i].id;
            mark();
        }
        function itemKey(e) {
            var rows = Array.prototype.map.call(q('dl-items').querySelectorAll('[data-iid]'), function (r) { return r.getAttribute('data-iid'); });
            if (!rows.length) return;
            var i = rows.indexOf(st.icur), k = e.key;
            if (k === 'ArrowDown') i = Math.min(rows.length - 1, i + 1);
            else if (k === 'ArrowUp') i = Math.max(0, i - 1);
            else if (k === 'Home') i = 0;
            else if (k === 'End') i = rows.length - 1;
            else if (k === 'Enter') { e.preventDefault(); if (st.icur) itemWin(); return; }
            else if (k === 'ContextMenu' || (k === 'F10' && e.shiftKey)) { e.preventDefault(); var r = q('dl-items').querySelector('.fbx-cur'); if (r) { var b = r.getBoundingClientRect(); itemMenu(b.left + 40, b.bottom); } return; }
            else return;
            e.preventDefault();
            st.icur = rows[Math.max(0, i)];
            markItem();
            var c = q('dl-items').querySelector('.fbx-cur');
            if (c) c.scrollIntoView({ block: 'nearest' });
        }
        load();
    }
    // a list's editor: Items (order, target folders, new and removed ones), Schedule and Settings (as Task Scheduler)
    function dlEditDlg(src, fromUrl, done) {
        var L = JSON.parse(JSON.stringify(src)), sc = L.sched, set = L.set, saved = null;
        var busy = ['run', 'pause', 'pausing', 'stopping'].indexOf(src.state) >= 0 || src.moving;
        var items = L.items.map(function (it, i) { return { id: it.id, kind: it.kind, label: it.label, url: it.url, size: it.size, done: it.done, state: it.state, loc: it.loc, path: it.path, move: false, tk: false, o: i }; });
        var cur = items.length ? 0 : -1, isort = { k: '', d: 1 };
        var opts = function (list, v) {
            if (!list.some(function (o) { return String(o[0]) === String(v); })) list = list.concat([[v, Math.round(v / 60) + ' minutes']]);
            return list.map(function (o) { return '<option value="' + o[0] + '"' + (String(o[0]) === String(v) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('');
        };
        var sel = function (id, list, v) { return '<select id="' + id + '">' + opts(list, v) + '</select>'; };
        var chk = function (id, on, label) { return '<label><input type="checkbox" id="' + id + '"' + (on ? ' checked' : '') + '> ' + label + '</label>'; };
        var REP = [[300, '5 minutes'], [600, '10 minutes'], [900, '15 minutes'], [1800, '30 minutes'], [3600, '1 hour'], [7200, '2 hours'], [14400, '4 hours'], [43200, '12 hours']];
        var DUR = [[900, '15 minutes'], [1800, '30 minutes'], [3600, '1 hour'], [43200, '12 hours'], [86400, '1 day'], [0, 'Indefinitely']];
        var RETRY = [[60, '1 minute'], [300, '5 minutes'], [600, '10 minutes'], [900, '15 minutes'], [1800, '30 minutes'], [3600, '1 hour'], [7200, '2 hours']];
        var LIMIT = [[3600, '1 hour'], [7200, '2 hours'], [14400, '4 hours'], [28800, '8 hours'], [43200, '12 hours'], [86400, '1 day'], [259200, '3 days']];
        var DEL = [[0, 'Immediately'], [86400, '1 day'], [604800, '7 days'], [2592000, '30 days'], [7776000, '90 days'], [15552000, '180 days'], [31536000, '365 days']];
        var DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        var start = sc.start || localDT(Math.ceil(Date.now() / 3600000) * 3600);          // the next full hour
        var box = function (attr, i, on, label) { return '<label><input type="checkbox" ' + attr + '="' + i + '"' + (on ? ' checked' : '') + '> ' + label + '</label>'; };
        var notes = [];
        if (busy) notes.push('An item that is downloading keeps its target folder until it is paused, stopped or finished.');
        if (fromUrl) notes.push('Add items in the Download manager that is open (Add to list).');
        notes.push('The items download one after the other, in this order: Ctrl+↑ and Ctrl+↓ move one; sorting by a column changes the order.');
        var pItems = '<div data-fp="items" class="fbx-fpage">' +
            '<label class="fbx-field"><span>Name</span><input type="text" id="de-name" maxlength="100" value="' + esc(L.name) + '"></label>' +
            '<div class="fbx-dtool">' + (fromUrl ? '' : '<button type="button" class="fbx-btn" id="de-add">Add item...</button>') +
                '<button type="button" class="fbx-btn" id="de-up">Move up</button><button type="button" class="fbx-btn" id="de-down">Move down</button>' +
                '<button type="button" class="fbx-btn" id="de-fold">Target folder...</button>' +
                '<button type="button" class="fbx-btn" id="de-rem">Remove</button></div>' +
            '<div class="fbx-flist fbx-ditems" id="de-items" tabindex="0" role="grid"></div>' +
            '<div class="fbx-hint" id="de-note">' + esc(notes.join(' ')) + '</div></div>';
        var pSched = '<div data-fp="sched" class="fbx-fpage fbx-off">' +
            '<div class="fbx-field fbx-dsched"><span>Start the list</span><div class="fbx-radios">' +
                [['none', 'Not set'], ['once', 'One time'], ['daily', 'Daily'], ['weekly', 'Weekly'], ['monthly', 'Monthly']].map(function (t) {
                    return '<label><input type="radio" name="ds-type" value="' + t[0] + '"' + (sc.type === t[0] ? ' checked' : '') + '> ' + t[1] + '</label>';
                }).join('') + '</div>' +
                '<span data-sf="t">Start</span><div data-sf="t"><input type="datetime-local" id="ds-start" value="' + esc(start) + '"></div>' +
                '<span data-sf="daily">Recur every</span><div data-sf="daily"><input type="number" id="ds-dev" min="1" max="365" value="' + (sc.type === 'daily' ? sc.every : 1) + '" style="width:5em"> days</div>' +
                '<span data-sf="weekly">Recur every</span><div data-sf="weekly"><input type="number" id="ds-wev" min="1" max="52" value="' + (sc.type === 'weekly' ? sc.every : 1) + '" style="width:5em"> weeks on:' +
                    '<div class="fbx-days">' + DAYS.map(function (n, i) { return box('data-wd', i + 1, sc.days.indexOf(i + 1) >= 0, n); }).join('') + '</div></div>' +
                '<span data-sf="monthly">Months</span><div data-sf="monthly"><div class="fbx-days">' + MONTHS.map(function (n, i) { return box('data-mo', i + 1, sc.months.indexOf(i + 1) >= 0, n.slice(0, 3)); }).join('') +
                    '</div><button type="button" class="fbx-lnk" id="ds-mall">all</button> <button type="button" class="fbx-lnk" id="ds-mnone">none</button></div>' +
                '<span data-sf="monthly">Days</span><div data-sf="monthly" class="fbx-days fbx-mdays">' +
                    Array.apply(null, Array(31)).map(function (x, i) { return box('data-md', i + 1, sc.mdays.indexOf(i + 1) >= 0, String(i + 1)); }).join('') + box('data-md', 'last', sc.mdays.indexOf('last') >= 0, 'Last') + '</div>' +
            '</div>' +
            '<div class="fbx-sec" data-sf="t">Advanced settings</div>' +
            '<div data-sf="t" class="fbx-dadv">' +
                '<div>' + chk('ds-rep', sc.rep.on, 'Repeat every') + ' ' + sel('ds-rev', REP, sc.rep.every) + ' for a duration of ' + sel('ds-rdur', DUR, sc.rep.dur) + '</div>' +
                '<div style="padding-left:24px">' + chk('ds-rstop', sc.rep.stop, 'Stop the list at the end of the repetition duration') + '</div>' +
                '<div>' + chk('ds-exp', sc.expire.on, 'Expire:') + ' <input type="datetime-local" id="ds-expat" value="' + esc(sc.expire.at || '') + '"></div>' +
            '</div>' +
            '<div class="fbx-hint" data-sf="none">The list starts only when you press Start now.</div></div>';
        var pSet = '<div data-fp="set" class="fbx-fpage fbx-off fbx-dadv">' +
            '<div>' + chk('dt-missed', set.missed, 'Run the list as soon as possible after a scheduled start is missed') + ' <span class="fbx-hint">(the NAS was off)</span></div>' +
            '<div>' + chk('dt-retry', set.retry.on, 'If the list finishes with errors, try the failed items again every') + ' ' + sel('dt-rev', RETRY, set.retry.every) +
                ' up to <input type="number" id="dt-rtimes" min="1" max="99" value="' + set.retry.times + '" style="width:4em"> times</div>' +
            '<div>' + chk('dt-limit', set.limit.on, 'Stop the list if it runs longer than') + ' ' + sel('dt-lim', LIMIT, set.limit.sec) + '</div>' +
            '<div>' + chk('dt-del', set.del.on, 'If the list is not scheduled to run again, delete it after') + ' ' + sel('dt-dels', DEL, set.del.sec) + ' <span class="fbx-hint">(the downloaded files stay)</span></div>' +
            '<div class="fbx-hint">If the list is still running when it is due to start again, that start is left out.</div></div>';
        var d = modal({ title: 'Edit list "' + src.name + '"', size: 'find', resizable: true, enter: false,
            body: '<div class="fbx-ftabs" role="tablist"><button type="button" data-ft="items" aria-pressed="true">Items</button><button type="button" data-ft="sched" aria-pressed="false">Schedule</button>' +
                '<button type="button" data-ft="set" aria-pressed="false">Settings</button></div><div class="fbx-fpages">' + pItems + pSched + pSet + '</div><div class="fbx-err" id="de-err"></div>',
            buttons: [{ label: 'Start now', action: function () { save(true); return false; } }, { label: 'Cancel', value: null },
                { label: 'Save', cls: 'fbx-pri', action: function () { save(false); return false; } }],
            onClick: onClick, onKey: onKey,
            onClose: function () { done(saved); } });
        var m = d.el, q = function (id) { return m.querySelector('#' + id); }, err = q('de-err');
        m.querySelectorAll('input[name=ds-type]').forEach(function (r) { r.addEventListener('change', typeChanged); });
        typeChanged();
        drawItems();
        function showPage(k) {
            m.querySelectorAll('[data-ft]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-ft') === k)); });
            m.querySelectorAll('[data-fp]').forEach(function (p) { p.classList.toggle('fbx-off', p.getAttribute('data-fp') !== k); });
        }
        function type() { return m.querySelector('input[name=ds-type]:checked').value; }
        function typeChanged() {
            var t = type(), day = new Date(q('ds-start').value || Date.now());
            m.querySelectorAll('[data-sf]').forEach(function (x) { var f = x.getAttribute('data-sf'); x.hidden = f === 't' ? t === 'none' : f !== t; });
            if (t === 'weekly' && !m.querySelector('[data-wd]:checked') && !isNaN(day)) m.querySelector('[data-wd="' + ((day.getDay() + 6) % 7 + 1) + '"]').checked = true;
            if (t === 'monthly' && !m.querySelector('[data-md]:checked') && !isNaN(day)) m.querySelector('[data-md="' + day.getDate() + '"]').checked = true;
        }
        function hasData(x) { return x.state === 'ok' || x.done > 0; }
        function downloaded(x) {
            if (x.isNew) return 'new';
            if (x.state === 'ok') return 'all' + (x.size > 0 ? ' (' + fmtSize(x.size, false) + ')' : '');
            return x.done > 0 ? fmtSize(x.done, false) + (x.size > 0 ? ' of ' + fmtSize(x.size, false) : '') : '-';
        }
        function drawItems() {
            var cols = [['tk', '✓'], ['o', '#'], ['label', 'Item'], ['target', 'Target folder'], ['done', 'Downloaded']];
            var b = q('de-items');
            b.innerHTML = '<div class="fbx-erow fbx-ahead">' + cols.map(function (c) {
                return '<button type="button" data-esort="' + c[0] + '"' + (c[0] === 'tk' ? ' class="fbx-tk" title="Sort by ticked"' : c[0] === 'o' ? ' class="fbx-r"' : '') + '>' + c[1] + dlArrow(isort, c[0]) + '</button>';
            }).join('') + '</div>' + (items.length ? items.map(function (x, i) {
                return '<div class="fbx-erow' + (i === cur ? ' fbx-cur' : '') + (x.tk ? ' fbx-tick' : '') + '" data-ei="' + i + '" title="' + esc(x.url || x.label) + '">' +
                    '<span class="fbx-tk"><input type="checkbox" tabindex="-1"' + (x.tk ? ' checked' : '') + '></span><span class="fbx-r">' + (i + 1) + '</span>' +
                    '<span>' + esc(x.label) + '</span><span title="' + esc(placeLabel(x.loc, x.path)) + '">' + esc(placeLabel(x.loc, x.path)) + (x.move ? ' <span class="fbx-hint">(files moved on Save)</span>' : '') + '</span>' +
                    '<span>' + (x.state === 'run' ? dlPill('run', 'downloading') : esc(downloaded(x))) + '</span></div>';
            }).join('') : '<div class="fbx-empty">No items yet.' + (fromUrl ? '' : ' Add some with Add item...') + '</div>');
            dlScroll(b);
        }
        function picked() { var t = items.filter(function (x) { return x.tk; }); return t.length ? t : cur >= 0 && items[cur] ? [items[cur]] : []; }
        function moveCur(dir) {
            var k = cur + dir;
            if (cur < 0 || k < 0 || k >= items.length) return;
            var t = items[cur]; items[cur] = items[k]; items[k] = t;
            cur = k;
            isort = { k: '', d: 1 };
            drawItems();
        }
        function remove() {
            var p = picked();
            if (p.some(function (x) { return x.state === 'run'; })) { err.textContent = 'An item that is downloading cannot be removed: pause or stop the list first.'; return; }
            items = items.filter(function (x) { return p.indexOf(x) < 0; });
            cur = Math.min(cur, items.length - 1);
            err.textContent = p.some(hasData) ? 'Partly downloaded files of the removed items are deleted when you save; finished ones stay.' : '';
            drawItems();
        }
        function targetFolder() {
            var p = picked();
            if (!p.length) return;
            if (p.some(function (x) { return x.state === 'run'; })) { err.textContent = 'An item that is downloading keeps its target folder: pause or stop the list, or untick it.'; return; }
            folderPicker(p[0].loc, p[0].path, S.loc ? { loc: S.loc.id, path: S.path } : null).then(function (to) {
                if (!to) return;
                var ex = p.filter(function (x) { return !x.isNew && (x.loc !== to.loc || x.path !== to.path); });
                var more = p.filter(function (x) { return x.isNew; }).reduce(function (a, x) { return a + (x.size || 0); }, 0);
                dlTargetCheck(L.id, ex, more, to, function (move) {
                    p.forEach(function (x) {
                        x.move = !x.isNew && move && x.kind !== 'ollama' && hasData(x) && (x.loc !== to.loc || x.path !== to.path || x.move);
                        x.loc = to.loc;
                        x.path = to.path;
                        x.tk = false;
                    });
                    err.textContent = '';
                    q('de-note').textContent = 'The new target folders are used when you save.';
                    drawItems();
                });
            });
        }
        function onClick(e) {
            var t = e.target.closest('[data-ft]');
            if (t) { showPage(t.getAttribute('data-ft')); return; }
            var id = e.target.id;
            if (id === 'de-add') {
                wgetDlg(null, { name: q('de-name').value.trim() || L.name, onItem: function (spec, pv) {
                    items.push({ isNew: true, spec: spec, kind: pv.kind, label: pv.label, size: pv.size, done: 0, state: 'wait', loc: spec.req.loc, path: spec.req.path, tk: false, url: spec.req.url || '', o: items.length });
                    cur = items.length - 1;
                    drawItems();
                } });
            }
            else if (id === 'de-up') moveCur(-1);
            else if (id === 'de-down') moveCur(1);
            else if (id === 'de-rem') remove();
            else if (id === 'de-fold') targetFolder();
            else if (id === 'ds-mall' || id === 'ds-mnone') m.querySelectorAll('[data-mo]').forEach(function (c) { c.checked = id === 'ds-mall'; });
            var h = e.target.closest('[data-esort]');
            if (h) {
                var k = h.getAttribute('data-esort'), was = items[cur];
                isort = isort.k === k ? { k: k, d: -isort.d } : { k: k, d: 1 };
                dlSort(items, isort, function (x, kk) {
                    return kk === 'tk' ? (x.tk ? 0 : 1) : kk === 'o' ? x.o : kk === 'done' ? (x.state === 'ok' ? x.size + 1e15 : x.done) : kk === 'target' ? placeLabel(x.loc, x.path).toLowerCase() : x.label.toLowerCase();
                });
                cur = items.indexOf(was);
                drawItems();
                return;
            }
            var r = e.target.closest('[data-ei]');
            if (r) {
                cur = +r.getAttribute('data-ei');
                if (e.target.closest('.fbx-tk')) items[cur].tk = !items[cur].tk;
                drawItems();
                q('de-items').focus();
            }
        }
        function onKey(e) {
            if (e.target.id !== 'de-items' || !items.length) return;
            var k = e.key;
            if ((e.ctrlKey || e.metaKey) && (k === 'ArrowUp' || k === 'ArrowDown')) { e.preventDefault(); moveCur(k === 'ArrowUp' ? -1 : 1); return; }
            if (k === 'ArrowDown') cur = Math.min(items.length - 1, cur + 1);
            else if (k === 'ArrowUp') cur = Math.max(0, cur - 1);
            else if (k === 'Home') cur = 0;
            else if (k === 'End') cur = items.length - 1;
            else if (k === ' ' || k === 'Insert') { if (cur < 0) cur = 0; items[cur].tk = !items[cur].tk; if (k === 'Insert') cur = Math.min(items.length - 1, cur + 1); }
            else if (k === 'Delete') remove();
            else return;
            e.preventDefault();
            drawItems();
        }
        function checked(attr) {
            return Array.prototype.map.call(m.querySelectorAll('[' + attr + ']:checked'), function (c) { var v = c.getAttribute(attr); return v === 'last' ? v : +v; });
        }
        function save(startNow) {
            var name = q('de-name').value.trim(), t = type(), ne = listNameCheck(name);
            if (ne) { showPage('items'); err.textContent = ne; return; }
            var req = { id: L.id, name: name,
                sched: { type: t, start: q('ds-start').value, every: t === 'weekly' ? +q('ds-wev').value : +q('ds-dev').value, days: checked('data-wd'), months: checked('data-mo'),
                    mdays: checked('data-md'), tz: tzName(),
                    rep: { on: q('ds-rep').checked, every: +q('ds-rev').value, dur: +q('ds-rdur').value, stop: q('ds-rstop').checked },
                    expire: { on: q('ds-exp').checked, at: q('ds-expat').value } },
                set: { missed: q('dt-missed').checked, retry: { on: q('dt-retry').checked, every: +q('dt-rev').value, times: +q('dt-rtimes').value },
                    limit: { on: q('dt-limit').checked, sec: +q('dt-lim').value }, del: { on: q('dt-del').checked, sec: +q('dt-dels').value } },
                items: items.map(function (x) { return x.isNew ? { 'new': x.spec, loc: x.loc, path: x.path } : { id: x.id, loc: x.loc, path: x.path, move: x.move }; }) };
            if (t !== 'none' && !req.sched.start) { showPage('sched'); err.textContent = 'Choose the date and time the list starts.'; return; }
            err.textContent = 'Saving...';
            api('dl_save', req).then(function (r) {
                if (!r.ok) { err.textContent = r.error; if (/start|expire|week|month|repetition|time/i.test(r.error)) showPage('sched'); return; }
                saved = r.list;
                if (!startNow) { d.close(1); return; }
                api('dl_cmd', { cmd: 'start', ids: [L.id] }).then(function (r2) {
                    if (!r2.ok || r2.message) { err.textContent = r2.ok ? r2.message : r2.error; return; }
                    pollJobs(true);
                    d.close(1);
                });
            });
        }
    }
    // before items get another target folder: may the user write there, is there room, and what is moved
    function dlTargetCheck(listId, ex, more, to, apply) {
        var move = true, dd = null;
        var line = function (k, t) { return '<div class="fbx-cl fbx-cl-' + k + '">' + (k === 'good' ? '✓ ' : k === 'bad' ? '✕ ' : '⚠ ') + esc(t) + '</div>'; };
        var run = function () {
            api('dl_target_check', { id: listId, items: ex.map(function (x) { return x.id; }), loc: to.loc, path: to.path, move: move, more: more }).then(function (r) {
                if (!dd) {
                    dd = modal({ title: 'Target folder', size: 'mid', body: '<div id="tc-body"></div>',
                        buttons: [{ label: 'Cancel', value: null }, { label: 'Apply', cls: 'fbx-pri', action: function () { apply(move); } }],
                        onClick: function (e) { if (e.target.id === 'tc-move') { move = e.target.checked; run(); } } });
                }
                var b = dd.el.querySelector('#tc-body'), ok = dd.el.querySelector('[data-b="1"]');
                var h = '<div>New target: <b>' + esc(placeLabel(to.loc, to.path)) + '</b></div>';
                if (!r.ok || !r.write) { b.innerHTML = h + line('bad', r.ok ? 'You cannot write there: ' + r.why : r.error); ok.disabled = true; return; }
                h += line('good', 'You can write there.');
                if (r.free < 0) h += line('warn', 'The free space there could not be read.');
                else if (r.need > r.free) h += line('warn', 'Not enough free space: the downloads need ' + fmtSize(r.need, false) + ', ' + fmtSize(r.free, false) + ' is free.');
                else h += line('good', fmtSize(r.free, false) + ' is free; the downloads need ' + fmtSize(r.need, false) + '.');
                if (r.unknown) h += '<div class="fbx-hint">' + r.unknown + (r.unknown === 1 ? ' item has' : ' items have') + ' no known size yet (it is known once it downloads).</div>';
                h += r.conflicts.length ? line('warn', 'Already there: ' + r.conflicts.slice(0, 5).join(', ') + (r.conflicts.length > 5 ? ' and ' + (r.conflicts.length - 5) + ' more' : '') +
                    '. Moved files get a free name ("name (2)"); downloads do what their item says when the name exists.') : line('good', 'No file with the same name there.');
                var nf = r.moveFinished, np = r.movePartial;
                if (nf + np) {
                    h += '<label style="margin-top:6px;display:block"><input type="checkbox" id="tc-move"' + (move ? ' checked' : '') + '> Move what is already downloaded (' +
                        [nf ? nf + ' finished' : '', np ? np + ' partly downloaded' : ''].filter(Boolean).join(', ') + ', ' + fmtSize(r.moveBytes, false) + ') to the new folder</label>' +
                        '<div class="fbx-hint">' + (move ? (r.cross ? 'Copied to the other volume, then removed from the old folder, when you save.' : 'Instant (the same volume), when you save.')
                            : 'Finished files stay where they are; partly downloaded files are removed and download again in the new folder.') + '</div>';
                }
                if (r.ollama) h += '<div class="fbx-hint">Ollama models are not moved: they share their parts with the other models in their folder.</div>';
                b.innerHTML = h;
                ok.disabled = false;
                ok.textContent = r.free >= 0 && r.need > r.free ? 'Apply anyway' : 'Apply';
            });
        };
        run();
    }
    // --- one item of a download list: its window (changed when it is not downloading, read only while it is),
    // its files with their progress, and the list's log ---
    var DLF = { wait: 'Waiting', run: 'Downloading', ok: 'Done', skip: 'Already there', err: 'Failed', stop: 'Stopped', part: 'Partly downloaded' };
    var DLFP = { wait: 'wait', run: 'run', ok: 'ok', skip: 'ok', err: 'err', stop: 'pause', part: 'pause' };
    function dlFileState(f) { return '<span class="fbx-pill fbx-p-' + (DLFP[f.st] || 'wait') + '"' + (f.e ? ' title="' + esc(f.e) + '"' : '') + '>' + esc(DLF[f.st] || f.st || '-') + '</span>'; }
    function dlFileBar(f) {
        var pct = f.s > 0 ? Math.min(100, Math.floor(f.d * 100 / f.s)) : (f.st === 'ok' || f.st === 'skip' ? 100 : 0);
        return '<span class="fbx-fbar"><span class="fbx-bar"><i style="width:' + pct + '%"></i></span><span>' + (f.s > 0 || pct ? pct + '%' : '') + '</span></span>';
    }
    function dlDur(sec) { sec = Math.max(0, Math.round(sec)); return sec < 60 ? sec + ' s' : sec < 3600 ? Math.floor(sec / 60) + ' min ' + (sec % 60) + ' s' : Math.floor(sec / 3600) + ' h ' + Math.floor(sec % 3600 / 60) + ' min'; }
    function dlItemDlg(listId, itemId, done) {
        var st = { info: null, rows: [], all: false, sort: { k: '', d: 1 }, cur: 0, ro: true, to: null, move: false, saved: false };
        var d = modal({ title: 'Item', size: 'find', resizable: true, enter: false,
            body: '<div id="di-body" class="fbx-hint">Loading...</div><div class="fbx-err" id="di-err"></div>',
            buttons: [{ label: 'Current progress', cls: 'fbx-left', action: function () { dlProgressDlg(listId, itemId); return false; } },
                { label: 'Log...', cls: 'fbx-left', action: function () { dlLogDlg(listId); return false; } },
                { label: 'Close', value: null }, { label: 'Save', cls: 'fbx-pri', action: function () { save(); return false; } }],
            onClick: onClick, onKey: onKey,
            onClose: function () { if (done) done(st.saved); } });
        var m = d.el, q = function (id) { return m.querySelector('#' + id); }, err = q('di-err');
        m.querySelector('[data-b="3"]').hidden = true;
        api('dl_item', { id: listId, item: itemId }).then(function (r) {
            if (!r.ok) { q('di-body').textContent = ''; err.textContent = r.error; return; }
            st.info = r.item;
            st.ro = r.item.state === 'run' || r.item.moving;
            var base = r.item.sub && r.item.model.indexOf('/') > 0 ? r.item.model.split('/')[1] + '/' : '';
            var prog = {};
            (r.files || []).forEach(function (f) { prog[f.n] = f; });
            if (r.item.kind === 'hf') {
                st.rows = r.item.files.map(function (f, i) { var p = prog[base + f.path] || {}; return { path: f.path, size: f.size, tk: true, d: p.d || 0, st: p.st || 'wait', e: p.e || '', o: i }; });
            } else {
                st.rows = (r.files || []).map(function (f, i) { return { path: f.n, size: f.s, tk: true, d: f.d, st: f.st, e: f.e, o: i }; });
            }
            render();
        });
        function render() {
            var it = st.info, dis = st.ro ? ' disabled' : '';
            m.querySelector('.fbx-dh h2').textContent = (st.ro ? 'Item (read only): ' : 'Edit item: ') + it.label;
            m.querySelector('[data-b="3"]').hidden = st.ro;
            var tgt = st.to ? placeLabel(st.to.loc, st.to.path) + ' (new' + (st.move ? ', the files are moved' : '') + ')' : placeLabel(it.loc, it.path);
            var f = function (label, html) { return '<label class="fbx-field"><span>' + label + '</span>' + html + '</label>'; };
            var h = (st.ro ? '<div class="fbx-note fbx-ronote">It is downloading: you can change it once the list is paused or stopped (or this item is finished).</div>' : '') +
                '<div class="fbx-field"><span>State</span><div>' + dlItemState(it, it.listState) + (it.err ? ' <span class="fbx-hint">' + esc(it.err) + '</span>' : '') +
                    ' <span class="fbx-hint">' + (it.state === 'ok' ? fmtSize(it.size, false) : it.done > 0 ? fmtSize(it.done, false) + (it.size > 0 ? ' of ' + fmtSize(it.size, false) : '') + ' downloaded' : '') + '</span></div></div>' +
                '<div class="fbx-field"><span>Target folder</span><div style="display:flex;gap:8px;align-items:center;min-width:0"><span id="di-tgt" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(tgt) + '</span>' +
                    '<button type="button" class="fbx-btn" id="di-fold"' + (st.ro ? ' disabled title="It is downloading"' : '') + '>Change...</button></div></div>';
            if (it.kind === 'url') {
                var pol = function (v, l) { return '<option value="' + v + '"' + ((it.policy || 'rename') === v ? ' selected' : '') + '>' + l + '</option>'; };
                h += f('Web address', '<input type="text" id="di-url" value="' + esc(it.url) + '"' + dis + '>') +
                    f('Save as', '<input type="text" id="di-name" value="' + esc(it.name) + '"' + dis + '>') +
                    f('If the name exists', '<select id="di-pol" style="justify-self:start"' + dis + '>' + pol('rename', 'Keep both (rename the new one)') + pol('overwrite', 'Overwrite') + pol('skip', 'Skip') + '</select>') +
                    f('Login', '<input type="text" id="di-login" value="' + esc(it.login) + '" autocomplete="off"' + dis + '>') +
                    f('Password', '<div style="display:flex;gap:10px;align-items:center"><input type="password" id="di-pass" autocomplete="new-password" placeholder="' + (it.hasPassword ? 'kept as it is' : '') + '"' + dis + ' style="flex:1">' +
                        (it.hasPassword ? '<label><input type="checkbox" id="di-nopass"' + dis + '> Remove it</label>' : '') + '</div>') +
                    '<div class="fbx-hint">Other wget options stay as they were set: ' + esc([it.cont ? 'continue' : '', it.nocert ? 'no certificate check' : '', it.agent ? 'browser agent' : '', it.timeout ? 'timeout ' + it.timeout + ' s' : '',
                        it.tries ? it.tries + ' tries' : '', it.rate ? 'rate ' + it.rate : '', it.header ? 'extra header' : ''].filter(Boolean).join(', ') || 'none') + '.</div>';
            } else if (it.kind === 'hf') {
                h += '<div class="fbx-field"><span>' + (it.bucket ? 'Bucket' : 'Model') + '</span><div>' + esc(it.model + (it.prefix ? ' › ' + it.prefix : '') + (it.rev && it.rev !== 'main' ? ' @ ' + it.rev.slice(0, 8) : '')) + ' <span class="fbx-hint">(Hugging Face)</span></div></div>' +
                    '<div class="fbx-field"><span></span><label><input type="checkbox" id="di-sub"' + (it.sub ? ' checked' : '') + dis + '> Into a folder named after the model (or bucket)</label></div>' +
                    f('Access token', '<div style="display:flex;gap:10px;align-items:center"><input type="password" id="di-token" autocomplete="off" placeholder="' + (it.hasToken ? 'kept as it is' : 'only for gated or private ones') + '"' + dis + ' style="flex:1">' +
                        (it.hasToken ? '<label><input type="checkbox" id="di-notoken"' + dis + '> Remove it</label>' : '') + '</div>') +
                    '<div class="fbx-row2" style="justify-content:space-between;align-items:center"><b>Files</b><span class="fbx-hint" id="di-sum"></span>' +
                        (st.ro ? '' : '<button type="button" class="fbx-btn" id="di-all"' + (st.all ? ' disabled' : '') + '>Show all files of the ' + (it.bucket ? 'bucket' : 'model') + '</button>') + '</div>' +
                    '<div class="fbx-flist fbx-difiles" id="di-files" tabindex="0" role="grid"></div>';
            } else {
                h += '<div class="fbx-field"><span>Model</span><div>' + esc(it.model) + ' <span class="fbx-hint">(Ollama)</span></div></div>' +
                    f('Tag', '<input type="text" id="di-tag" value="' + esc(it.tag) + '" style="width:16em;justify-self:start"' + dis + '>') +
                    '<div class="fbx-row2" style="justify-content:space-between"><b>Parts</b><span class="fbx-hint" id="di-sum"></span></div>' +
                    '<div class="fbx-flist fbx-difiles" id="di-files" tabindex="0" role="grid"></div>';
            }
            if (it.kind === 'url' && st.rows.length) h += '<div class="fbx-hint" style="margin-top:6px">On the disk: ' + esc(st.rows[0].path) + ' - ' + (DLF[st.rows[0].st] || '') + (st.rows[0].d > 0 ? ', ' + fmtSize(st.rows[0].d, false) : '') + '.</div>';
            q('di-body').className = '';
            q('di-body').innerHTML = h;
            drawFiles();
        }
        function view() {
            return dlSort(st.rows.slice(), st.sort, function (x, k) { return k === 'tk' ? (x.tk ? 0 : 1) : k === 'size' ? x.size : k === 'd' ? x.d : k === 'st' ? (DLF[x.st] || '') : k === 'o' ? x.o : x.path.toLowerCase(); });
        }
        function drawFiles() {
            var b = q('di-files');
            if (!b) return;
            var ollama = st.info.kind === 'ollama';
            var cols = (ollama ? [] : [['tk', '✓']]).concat([['path', ollama ? 'Part' : 'File'], ['size', 'Size'], ['d', 'Downloaded'], ['st', 'State']]);
            var rows = view();
            b.classList.toggle('fbx-noTick', ollama);
            b.innerHTML = '<div class="fbx-frow fbx-ahead">' + cols.map(function (c) {
                return '<button type="button" data-fsort="' + c[0] + '"' + (c[0] === 'tk' ? ' class="fbx-tk" title="Sort by ticked"' : c[0] === 'size' || c[0] === 'd' ? ' class="fbx-r"' : '') + '>' + c[1] + dlArrow(st.sort, c[0]) + '</button>';
            }).join('') + '</div>' + (rows.length ? rows.map(function (x) {
                var i = st.rows.indexOf(x);
                return '<div class="fbx-frow' + (i === st.cur ? ' fbx-cur' : '') + (x.tk && !ollama ? ' fbx-tick' : '') + '" data-fi="' + i + '" title="' + esc(x.path + (x.e ? '\n' + x.e : '')) + '">' +
                    (ollama ? '' : '<span class="fbx-tk"><input type="checkbox" tabindex="-1"' + (x.tk ? ' checked' : '') + (st.ro ? ' disabled' : '') + '></span>') +
                    '<span>' + esc(x.path) + '</span><span class="fbx-r">' + (x.size > 0 ? fmtSize(x.size, false) : '?') + '</span><span class="fbx-r">' + (x.d > 0 ? fmtSize(x.d, false) : '-') + '</span>' +
                    '<span>' + dlFileState(x) + '</span></div>';
            }).join('') : '<div class="fbx-empty">' + (ollama ? 'Its parts are known once it has started (they are read from the model\'s manifest).' : 'No files.') + '</div>');
            var tk = st.rows.filter(function (x) { return x.tk; }), sz = tk.reduce(function (a, x) { return a + (x.size || 0); }, 0);
            var ok = st.rows.filter(function (x) { return x.st === 'ok' || x.st === 'skip'; }).length;
            q('di-sum').textContent = (ollama ? st.rows.length + ' parts' : tk.length + ' of ' + st.rows.length + ' ticked, ' + fmtSize(sz, false)) + ' · ' + ok + ' done';
            dlScroll(b);
        }
        function showAll() {
            var it = st.info, b = q('di-all');
            if (b) b.disabled = true;
            err.textContent = 'Asking Hugging Face...';
            var tok = q('di-token') ? q('di-token').value.trim() : '';
            api('ai_query', it.bucket ? { what: 'hf_bucket_files', id: it.model, prefix: it.prefix, token: tok } : { what: 'hf_files', id: it.model, token: tok }).then(function (r) {
                if (!r.ok) { err.textContent = r.error + (it.hasToken && !tok ? ' (the saved token is not sent from here: type it to see the files of a gated or private one)' : ''); if (b) b.disabled = false; return; }
                err.textContent = r.more ? 'The bucket has more files than can be listed here; the first ones are shown.' : '';
                var have = {};
                st.rows.forEach(function (x) { have[x.path] = x; });
                r.files.forEach(function (f) {
                    if (have[f.path]) { if (f.size > 0) have[f.path].size = f.size; return; }
                    st.rows.push({ path: f.path, size: f.size, tk: false, d: 0, st: 'wait', e: '', o: st.rows.length });
                });
                st.all = true;
                drawFiles();
            });
        }
        function changeTarget() {
            var it = st.info, cur = st.to || { loc: it.loc, path: it.path };
            folderPicker(cur.loc, cur.path, S.loc ? { loc: S.loc.id, path: S.path } : null).then(function (to) {
                if (!to) return;
                if (to.loc === it.loc && to.path === it.path) { st.to = null; render(); return; }
                dlTargetCheck(listId, [{ id: it.id }], 0, to, function (move) { st.to = to; st.move = move && it.kind !== 'ollama'; q('di-tgt').textContent = placeLabel(to.loc, to.path) + ' (new' + (st.move ? ', the files are moved' : '') + ')'; });
            });
        }
        function toggleRow(i) { if (st.ro || st.info.kind !== 'hf' || !st.rows[i]) return; st.rows[i].tk = !st.rows[i].tk; drawFiles(); }
        function onClick(e) {
            var id = e.target.id;
            if (id === 'di-all') { showAll(); return; }
            if (id === 'di-fold') { changeTarget(); return; }
            var h = e.target.closest('[data-fsort]');
            if (h) { var k = h.getAttribute('data-fsort'); st.sort = st.sort.k === k ? { k: k, d: -st.sort.d } : { k: k, d: 1 }; drawFiles(); return; }
            var r = e.target.closest('[data-fi]');
            if (r) {
                st.cur = +r.getAttribute('data-fi');
                if (e.target.closest('.fbx-tk')) toggleRow(st.cur); else drawFiles();
                q('di-files').focus();
            }
        }
        function onKey(e) {
            if (e.target.id !== 'di-files' || !st.rows.length) return;
            var rows = view(), i = rows.indexOf(st.rows[st.cur]), k = e.key;
            if (k === 'ArrowDown') i = Math.min(rows.length - 1, i + 1);
            else if (k === 'ArrowUp') i = Math.max(0, i - 1);
            else if (k === 'Home') i = 0;
            else if (k === 'End') i = rows.length - 1;
            else if (k === ' ' || k === 'Insert') { e.preventDefault(); toggleRow(st.cur); if (k === 'Insert') { i = Math.min(rows.length - 1, i + 1); st.cur = st.rows.indexOf(rows[i]); drawFiles(); } return; }
            else return;
            e.preventDefault();
            st.cur = st.rows.indexOf(rows[Math.max(0, i)]);
            drawFiles();
        }
        function save() {
            var it = st.info, to = st.to || { loc: it.loc, path: it.path }, req, x = { id: listId, item: itemId, move: st.move };
            if (it.kind === 'url') {
                var url = q('di-url').value.trim(), name = q('di-name').value.trim();
                if (!/^(https?|ftp):\/\/\S+$/i.test(url)) { err.textContent = 'Give a web address that starts with http://, https:// or ftp://.'; return; }
                var ne = nameCheck(name);
                if (ne) { err.textContent = ne; return; }
                req = { loc: to.loc, path: to.path, url: url, name: name, policy: q('di-pol').value, cont: it.cont, nocert: it.nocert, agent: it.agent, login: q('di-login').value,
                    password: q('di-pass').value, header: it.header, timeout: it.timeout, tries: it.tries, rate: it.rate, owner: it.owner };
                x.keepPassword = !q('di-pass').value && !(q('di-nopass') && q('di-nopass').checked);
                x.spec = { kind: 'wget', req: req };
            } else if (it.kind === 'hf') {
                var files = st.rows.filter(function (r) { return r.tk; }).map(function (r) { return { path: r.path, size: r.size }; });
                if (!files.length) { err.textContent = 'Tick the files to download.'; return; }
                req = { service: 'hf', id: it.model, loc: to.loc, path: to.path, owner: it.owner, token: q('di-token').value.trim(), sub: q('di-sub').checked, rev: it.rev, bucket: it.bucket, prefix: it.prefix, files: files };
                x.keepToken = !req.token && !(q('di-notoken') && q('di-notoken').checked);
                x.spec = { kind: 'ai', req: req };
            } else {
                var tag = q('di-tag').value.trim() || 'latest';
                req = { service: 'ollama', id: it.model, tag: tag, loc: to.loc, path: to.path, owner: it.owner, size: tag === it.tag ? it.size : 0 };
                x.spec = { kind: 'ai', req: req };
            }
            err.textContent = 'Saving...';
            api('dl_item_save', x).then(function (r) {
                if (!r.ok) { err.textContent = r.error; return; }
                st.saved = true;
                d.close(1);
            });
        }
    }
    // what an item is downloading now: its files, each with its progress (refreshed while it runs)
    function dlProgressDlg(listId, itemId) {
        var st = { r: null, sort: { k: '', d: 1 }, t: 0, closed: false };
        var d = modal({ title: 'Current progress', size: 'find', resizable: true, enter: false,
            body: '<div id="dp-head" class="fbx-dphead">Loading...</div><div class="fbx-flist fbx-dpfiles" id="dp-files" tabindex="0" role="grid"></div><div class="fbx-hint" id="dp-sum"></div><div class="fbx-err" id="dp-err"></div>',
            buttons: [{ label: 'Log...', cls: 'fbx-left', action: function () { dlLogDlg(listId); return false; } }, { label: 'Close', cls: 'fbx-pri', value: null }],
            onClick: function (e) {
                var h = e.target.closest('[data-psort]');
                if (h) { var k = h.getAttribute('data-psort'); st.sort = st.sort.k === k ? { k: k, d: -st.sort.d } : { k: k, d: 1 }; draw(); }
            },
            onClose: function () { st.closed = true; clearTimeout(st.t); } });
        var m = d.el, q = function (id) { return m.querySelector('#' + id); };
        function load() {
            clearTimeout(st.t);
            var my = st.seq = (st.seq || 0) + 1;
            api('dl_item', { id: listId, item: itemId, passive: 1 }).then(function (r) {
                if (st.closed || my !== st.seq) return;
                if (!r.ok) { q('dp-err').textContent = r.error; if (r.busy) st.t = setTimeout(load, 20000); return; }
                q('dp-err').textContent = '';
                st.r = r;
                draw();
                if (r.running || r.item.state === 'run') st.t = setTimeout(load, 2500);
            });
        }
        function draw() {
            var r = st.r, it = r.item;
            m.querySelector('.fbx-dh h2').textContent = 'Current progress: ' + it.label;
            var h = dlItemState(it, it.listState);
            if (r.running) {
                var pct = r.bytes > 0 ? Math.min(100, Math.floor(r.bytesDone * 100 / r.bytes)) : 0, el = r.started ? Date.now() / 1000 - r.started : 0;
                var left = r.speed > 0 && r.bytes > r.bytesDone ? (r.bytes - r.bytesDone) / r.speed : -1;
                h += ' <b>' + esc(r.current || '') + '</b><div class="fbx-bar" style="width:100%;height:10px;border-radius:5px;margin:6px 0"><i style="width:' + pct + '%"></i></div>' +
                    '<div class="fbx-hint">' + (r.bytes > 0 ? pct + '% · ' + fmtSize(r.bytesDone, false) + ' of ' + fmtSize(r.bytes, false) : fmtSize(r.bytesDone, false) + ' so far') +
                    (r.speed > 0 ? ' · ' + fmtSize(r.speed, false) + '/s' : '') + (el > 0 ? ' · running for ' + dlDur(el) : '') + (left >= 0 ? ' · about ' + dlDur(left) + ' left' : '') + '</div>';
            } else {
                h += ' <span class="fbx-hint">' + (it.state === 'run' ? 'Starting...' : 'Not downloading now: this is what is on the disk.') + (it.err ? ' ' + esc(it.err) : '') + '</span>';
            }
            q('dp-head').innerHTML = h;
            var cols = [['n', 'File'], ['s', 'Size'], ['d', 'Downloaded'], ['p', 'Progress'], ['st', 'State']];
            var rows = dlSort(r.files.map(function (f, i) { return { f: f, i: i }; }), st.sort, function (x, k) {
                return k === 'n' ? x.f.n.toLowerCase() : k === 's' ? x.f.s : k === 'd' ? x.f.d : k === 'p' ? (x.f.s > 0 ? x.f.d / x.f.s : 0) : k === 'st' ? (DLF[x.f.st] || '') : x.i;
            });
            var b = q('dp-files'), top = b.scrollTop;
            b.innerHTML = '<div class="fbx-prow fbx-ahead">' + cols.map(function (c) {
                return '<button type="button" data-psort="' + c[0] + '"' + (c[0] === 's' || c[0] === 'd' ? ' class="fbx-r"' : '') + '>' + c[1] + dlArrow(st.sort, c[0]) + '</button>';
            }).join('') + '</div>' + (rows.length ? rows.map(function (x) {
                var f = x.f;
                return '<div class="fbx-prow' + (f.st === 'run' ? ' fbx-cur' : '') + '" title="' + esc(f.n + (f.e ? '\n' + f.e : '')) + '"><span>' + esc(f.n) + '</span><span class="fbx-r">' + (f.s > 0 ? fmtSize(f.s, false) : '?') + '</span>' +
                    '<span class="fbx-r">' + (f.d > 0 ? fmtSize(f.d, false) : '-') + '</span><span>' + dlFileBar(f) + '</span><span>' + dlFileState(f) + '</span></div>';
            }).join('') : '<div class="fbx-empty">' + (it.kind === 'ollama' ? 'Its parts are known once it has started.' : 'No files.') + '</div>');
            b.scrollTop = top;
            var c = { ok: 0, err: 0 };
            r.files.forEach(function (f) { if (f.st === 'ok' || f.st === 'skip') c.ok++; else if (f.st === 'err') c.err++; });
            q('dp-sum').textContent = r.files.length ? c.ok + ' of ' + r.files.length + ' file' + (r.files.length === 1 ? '' : 's') + ' done' + (c.err ? ', ' + c.err + ' failed (hover for the reason)' : '') + '.' : '';
        }
        load();
    }
    // a list's log: what each run did, the errors with what wget said, and the totals
    function dlLogDlg(listId) {
        var st = { t: 0, closed: false };
        var d = modal({ title: 'Log', size: 'find', resizable: true, enter: false,
            body: '<pre class="fbx-log" id="lg-text" tabindex="0"></pre><div class="fbx-hint" id="lg-hint"></div><div class="fbx-err" id="lg-err"></div>',
            buttons: [{ label: 'Clear log', cls: 'fbx-left', action: function () { clear(); return false; } }, { label: 'Refresh', cls: 'fbx-left', action: function () { load(); return false; } },
                { label: 'Close', cls: 'fbx-pri', value: null }],
            onClose: function () { st.closed = true; clearTimeout(st.t); } });
        var m = d.el, q = function (id) { return m.querySelector('#' + id); };
        function show(r) {
            var pre = q('lg-text'), end = pre.scrollTop + pre.clientHeight >= pre.scrollHeight - 30;
            m.querySelector('.fbx-dh h2').textContent = 'Log of "' + r.name + '"';
            pre.textContent = r.text || '(nothing logged yet: the log fills when the list runs)';
            if (end) pre.scrollTop = pre.scrollHeight;
            q('lg-hint').textContent = (r.size > 0 ? fmtSize(r.size, false) + ' · ' : '') + 'Times are the list\'s own (its time zone). Addresses are shown without their query part, and passwords and tokens are never written.';
        }
        function load() {
            clearTimeout(st.t);
            var my = st.seq = (st.seq || 0) + 1;
            api('dl_log', { id: listId, passive: 1 }).then(function (r) {
                if (st.closed || my !== st.seq) return;
                if (!r.ok) { q('lg-err').textContent = r.error; if (r.busy) st.t = setTimeout(load, 20000); return; }
                q('lg-err').textContent = '';
                show(r);
                if (['run'].indexOf(r.state) >= 0) st.t = setTimeout(load, 4000);
            });
        }
        function clear() {
            modal({ title: 'Clear log', body: '<div>Clear the log of this list?</div>', buttons: [{ label: 'Cancel', value: null }, { label: 'Clear', cls: 'fbx-danger', value: 1 }],
                onClose: function (v) {
                    if (!v) return;
                    api('dl_log', { id: listId, clear: 1 }).then(function (r) { if (!r.ok) { q('lg-err').textContent = r.error; return; } show(r); });
                } });
        }
        load();
    }
    // the progress of a download, with Cancel (Hide leaves it running; the line above the keys still shows it)
    function wgetProgress(id, name) {
        var t = 0, closed = false;
        var d = modal({ title: 'Downloading "' + name + '"',
            body: '<div class="fbx-bar" style="width:100%;height:12px;border-radius:6px"><i id="fbx-wp-bar" style="width:0"></i></div><div id="fbx-wp-txt">Starting...</div>',
            buttons: [{ label: 'Cancel download', cls: 'fbx-danger', action: function (m) {
                api('job_cancel', { id: id });
                m.querySelector('#fbx-wp-txt').textContent = 'Cancelling...';
                return false;                               // closes when the NAS has stopped it
            } },
                { label: 'Hide', cls: 'fbx-pri', value: null }],
            onClose: function () { closed = true; clearTimeout(t); } });
        var bar = d.el.querySelector('#fbx-wp-bar'), txt = d.el.querySelector('#fbx-wp-txt');
        var tick = function () {
            api('jobs').then(function (r) {
                if (closed) return;
                if (!r.ok) { if (r.busy) t = setTimeout(tick, 15000); return; }
                var j = r.jobs.filter(function (x) { return x.id === id; })[0];
                if (!j) { t = setTimeout(tick, 1000); return; }
                var pct = j.bytes ? Math.min(100, Math.floor(j.bytesDone * 100 / j.bytes)) : 0;
                bar.style.width = (j.bytes ? pct : 0) + '%';
                var left = j.speed > 0 && j.bytes ? Math.round((j.bytes - j.bytesDone) / j.speed) : -1;
                txt.textContent = (j.files > 1 ? 'File ' + Math.min(j.files, j.filesDone + 1) + ' of ' + j.files + (j.current ? ' (' + j.current + ')' : '') + ' · ' : '') +
                    (j.bytes ? pct + '% · ' + fmtSize(j.bytesDone, false) + ' of ' + fmtSize(j.bytes, false) : fmtSize(j.bytesDone, false) + ' so far') +
                    (j.speed > 0 ? ' · ' + fmtSize(j.speed, false) + '/s' : '') + (left >= 0 ? ' · about ' + (left >= 60 ? Math.round(left / 60) + ' min' : left + ' s') + ' left' : '');
                if (j.state === 'done') { d.close(); flash('Downloaded: ' + (j.current || name)); refreshAll(); pollJobs(); return; }
                if (j.state === 'failed') { d.close(); alertBox('Download manager', (j.errors || []).join('\n') || 'wget stopped with an error.'); refreshAll(); return; }
                if (j.state === 'cancelled') { d.close(); flash('The download was cancelled.'); refreshAll(); return; }
                t = setTimeout(tick, 1500);
            });
        };
        tick();
        pollJobs();
    }

    // --- view and edit -------------------------------------------------------------------------------------
    // The View window shows a file as what it is (a viewer for its kind, the first switch), as Text, as Hex, or as
    // Text only (the readable runs, like strings). A viewer: its switch label, the names it takes, media: it steps
    // through the folder's pictures, videos and sounds (‹ › and the arrow keys), text: it shows the file's text.
    var VIEWERS = [
        { id: 'img', label: 'Picture', re: /\.(jpe?g|png|gif|webp|bmp|ico|avif|svg)$/i, media: true },
        { id: 'video', label: 'Video', re: VID, media: true },
        { id: 'audio', label: 'Sound', re: AUD, media: true },
        { id: 'pdf', label: 'PDF', re: PDF },
        { id: 'md', label: 'Markdown', re: /\.(md|markdown|mdown|mkdn?|mdwn)$/i, text: true },
        { id: 'json', label: 'Formatted', re: /\.(json|geojson|webmanifest|ipynb)$/i, text: true },
        { id: 'csv', label: 'Table', re: /\.(csv|tsv)$/i, text: true },
        { id: 'html', label: 'Page', re: /\.x?html?$/i, text: true }
    ];
    function viewerOf(n) { for (var i = 0; i < VIEWERS.length; i++) if (VIEWERS[i].re.test(n)) return VIEWERS[i]; return null; }
    // at: { path } to show a file of another folder of the location (a link in a Markdown file)
    function view(it, at) {
        var n = it.n, vw = viewerOf(n), loc = S.loc.id, path = at ? at.path : S.path, PAGE = 65536;
        var fileUrl = function (p, name) {
            return BASE + 'dl.php?loc=' + encodeURIComponent(loc) + '&path=' + encodeURIComponent(p) + '&name=' + encodeURIComponent(name) + '&inline=1' + (S.as ? '&as=' + encodeURIComponent(S.as) : '');
        };
        var url = fileUrl(path, n);
        var media = at ? [] : S.view.filter(function (x) { var v = !x.d && viewerOf(x.n); return v && v.media; });
        var idx = vw && vw.media ? media.indexOf(it) : -1;
        var nav = idx >= 0 && media.length > 1 ?
            '<button type="button" class="fbx-btn" data-nav="-1" aria-label="Previous (Left)">‹</button><button type="button" class="fbx-btn" data-nav="1" aria-label="Next (Right)">›</button>' : '';
        // a picture (but an SVG), a video, a sound or a PDF has no text to show
        var st = { bytes: [], size: 0, binary: vw && !vw.text && !/\.svg$/i.test(n) ? true : null, text: null, textErr: '', textAsked: null, mode: vw ? vw.id : '' };
        var d = modal({ title: n, size: 'ved', resizable: true, body: '<div class="fbx-view" id="fbx-vt"><div class="fbx-hint">Loading...</div></div>',
            headLeft: '<span class="fbx-switch" id="fbx-vmodes" role="group" aria-label="Show as"></span>' +
                '<label class="fbx-wrapl" id="fbx-vwrapl" hidden><input type="checkbox" id="fbx-vwrap"' + (S.wrap !== false ? ' checked' : '') + '> Word wrap</label>',
            headExtra: nav + '<a class="fbx-btn" style="display:inline-flex;align-items:center;text-decoration:none" href="' + esc(fileUrl(path, n).replace('&inline=1', '')) + '" download>' + svg('download', 14) + '&nbsp;Download</a>',
            onKey: function (e) {
                if (idx >= 0 && st.mode === vw.id && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) { e.preventDefault(); step(e.key === 'ArrowRight' ? 1 : -1); }
                if (e.key === 'F3') { e.preventDefault(); d.close(); }
            },
            onClick: onClick });
        var m = d.el, box = function () { return m.querySelector('#fbx-vt'); };
        m.querySelector('#fbx-vwrap').addEventListener('change', function (e) {
            S.wrap = e.target.checked;
            var c = box() && box().querySelector('.fbx-code');
            if (c) c.classList.toggle('fbx-wrap', S.wrap);
        });
        function step(k) {
            var nx = media[(idx + k + media.length) % media.length];
            d.close();
            for (var i = 0; i < S.view.length; i++) if (S.view[i] === nx) setCur(i + (S.path ? 1 : 0));
            view(nx);
        }
        function onClick(e) {
            var b = e.target.closest('[data-nav]');
            if (b) { step(+b.getAttribute('data-nav')); return; }
            var x = e.target.closest('[data-vm]');
            if (x) { st.mode = x.getAttribute('data-vm'); show(); return; }
            if (e.target.closest('[data-more]')) { loadBytes(true).then(show); return; }
            var a = e.target.closest('a[data-anchor]');
            if (a) {
                e.preventDefault();
                var h = box().querySelector('[id="md-' + mdSlug(a.getAttribute('data-anchor')) + '"]');
                if (h) h.scrollIntoView({ block: 'start' });
                return;
            }
            a = e.target.closest('a[data-mdlink]');
            if (a) { e.preventDefault(); openLink(a.getAttribute('data-mdlink')); }
        }
        // a link in a Markdown file to another file or folder of the location
        function openLink(rel) {
            var p = mdPath(rel, path);
            if (!p) { flash('That link leads outside the location.'); return; }
            if (/\/$/.test(rel.split(/[?#]/)[0]) || !p.name) { d.close(); go(loc, p.name ? (p.path ? p.path + '/' : '') + p.name : p.path); return; }
            d.close();
            var same = !at && p.path === S.path ? S.view.filter(function (x) { return x.n === p.name; })[0] : null;
            if (same && same.d) { go(loc, (p.path ? p.path + '/' : '') + p.name); return; }
            view(same || { n: p.name, d: false }, same ? null : { path: p.path });
        }
        function setModes() {
            var list = (vw ? [[vw.id, vw.label]] : []).concat(st.binary === true ? [] : [['text', 'Text']]).concat([['hex', 'Hex'], ['strings', 'Text only']]);
            m.querySelector('#fbx-vmodes').innerHTML = list.map(function (x) {
                return '<button type="button" data-vm="' + x[0] + '" aria-pressed="' + (st.mode === x[0]) + '"' + (vw && x[0] === vw.id ? ' title="As it is meant to be seen"' : '') + '>' + x[1] + '</button>';
            }).join('');
            m.querySelector('#fbx-vwrapl').hidden = !(st.mode === 'text' || st.mode === 'json') || st.text === null;
        }
        function loaded() { return st.bytes.reduce(function (a, b) { return a + b.length; }, 0); }
        function loadBytes(more) {
            if (st.bytes.length && !more) return Promise.resolve(true);
            return api('read_bytes', { loc: loc, path: path, name: n, offset: loaded(), length: PAGE }).then(function (r) {
                if (!r.ok) { st.bytesErr = r.error; return false; }
                var bin = atob(r.bytes.data), a = new Uint8Array(bin.length);
                for (var i = 0; i < bin.length; i++) a[i] = bin.charCodeAt(i);
                if (!st.bytes.length && st.binary === null) st.binary = r.bytes.binary;
                st.bytes.push(a);
                st.size = r.bytes.size;
                return true;
            });
        }
        function loadText() {
            if (!st.textAsked) {
                st.textAsked = api('read_text', { loc: loc, path: path, name: n, mode: 'view' }).then(function (r) {
                    if (r.ok) st.text = r.file.text; else st.textErr = r.error;
                    if (!r.ok && /not a text/.test(r.error)) st.binary = true;
                });
            }
            return st.textAsked;
        }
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
        // line numbers beside each line; with word wrap the number stays at the start of its line
        function codeHtml(text) {
            var lines = text.split('\n');
            if (lines.length > 1 && lines[lines.length - 1] === '') lines.pop();
            return '<div class="fbx-code' + (S.wrap !== false ? ' fbx-wrap' : '') + '">' + lines.map(function (l, i) { return '<i>' + (i + 1) + '</i><span>' + esc(l.replace(/\r$/, '')) + '</span>'; }).join('') + '</div>';
        }
        function noText(b) {
            b.innerHTML = '<div style="text-align:center"><div>' + esc(st.textErr) + '</div><div class="fbx-hint" style="margin-top:8px">Try Hex or Text only, or Download it.</div></div>';
        }
        function show() {
            var b = box(), mode = st.mode;
            if (!b) return;
            setModes();
            if (vw && mode === vw.id && !vw.text) {
                if (vw.id === 'img') b.innerHTML = '<img src="' + esc(url) + '" alt="' + esc(n) + '">';
                else if (vw.id === 'video') b.innerHTML = '<video src="' + esc(url) + '" controls autoplay></video>';
                else if (vw.id === 'audio') b.innerHTML = '<audio src="' + esc(url) + '" controls autoplay></audio>';
                else b.innerHTML = '<iframe src="' + esc(url) + '" title="' + esc(n) + '"></iframe>';
                return;
            }
            if (mode === 'hex' || mode === 'strings') {
                b.innerHTML = '<div class="fbx-hint">Loading...</div>';
                loadBytes(false).then(function (ok) {
                    if (st.mode !== mode || !box()) return;
                    if (!ok) { b.innerHTML = '<div>' + esc(st.bytesErr) + '</div>'; return; }
                    setModes();
                    b.innerHTML = '<div style="flex:1;align-self:stretch;overflow:auto;background:#fff"><pre style="overflow:visible"></pre>' + more() + '</div>';
                    var pre = b.querySelector('pre');
                    pre.style.whiteSpace = mode === 'hex' ? 'pre' : 'pre-wrap';
                    pre.textContent = mode === 'hex' ? hexText() : stringsText();
                });
                return;
            }
            b.innerHTML = '<div class="fbx-hint">Loading...</div>';
            loadText().then(function () {
                if (st.mode !== mode || !box()) return;
                setModes();
                if (st.text === null) { noText(b); return; }
                if (mode === 'text') { b.innerHTML = codeHtml(st.text); return; }
                if (mode === 'md') {
                    b.innerHTML = '<div class="fbx-md"></div>';
                    b.firstChild.appendChild(mdRender(st.text, function (src) {
                        var p = mdPath(src, path);
                        return p && p.name ? fileUrl(p.path, p.name) : '';
                    }));
                } else if (mode === 'json') {
                    var pretty = null, why = '';
                    try { pretty = JSON.stringify(JSON.parse(st.text), null, 2); } catch (er) { why = er.message; }
                    b.innerHTML = pretty !== null ? codeHtml(pretty)
                        : '<div style="flex:1;align-self:stretch;display:flex;flex-direction:column;min-height:0"><div class="fbx-err" style="padding:6px 10px">Not valid JSON (' + esc(why) + '): shown as it is.</div>' + codeHtml(st.text) + '</div>';
                } else if (mode === 'csv') {
                    b.innerHTML = csvHtml(st.text, /\.tsv$/i.test(n));
                } else if (mode === 'html') {
                    // its own page, without scripts, forms or plug-ins, and without access to this one
                    b.innerHTML = '<div style="flex:1;align-self:stretch;display:flex;flex-direction:column;min-height:0"><div class="fbx-hint" style="padding:4px 10px">Shown without its scripts; pictures and styles of its own folder are not loaded.</div><iframe sandbox="" referrerpolicy="no-referrer"></iframe></div>';
                    b.querySelector('iframe').srcdoc = st.text;
                }
            });
        }
        // the first look: the viewer for its kind; otherwise text, or hex when it is not text
        if (st.mode) { show(); return; }
        loadBytes(false).then(function (ok) {
            if (!ok) { box().innerHTML = '<div>' + esc(st.bytesErr) + '</div>'; return; }
            if (st.binary) { st.mode = 'hex'; show(); return; }
            loadText().then(function () { st.mode = st.text !== null ? 'text' : 'hex'; show(); });
        });
    }
    // a path in a Markdown file (a link or a picture), from the file's folder: { path, name } in the location, or
    // null when it leads above the location's top
    function mdPath(rel, from) {
        rel = String(rel).split(/[?#]/)[0];
        try { rel = decodeURIComponent(rel); } catch (e) { /* as it is */ }
        var segs = rel.charAt(0) === '/' ? [] : (from || '').split('/').filter(Boolean);
        var parts = rel.split('/');
        for (var i = 0; i < parts.length; i++) {
            var s = parts[i];
            if (s === '' || s === '.') continue;
            if (s === '..') { if (!segs.length) return null; segs.pop(); continue; }
            segs.push(s);
        }
        if (/\/$/.test(rel)) return { path: segs.join('/'), name: '' };
        var name = segs.pop() || '';
        return { path: segs.join('/'), name: name };
    }
    function mdSlug(s) { return String(s).toLowerCase().replace(/<[^>]*>/g, '').replace(/&[a-z#0-9]+;/g, '').replace(/[^\wÀ-￿ -]/g, '').trim().replace(/\s+/g, '-'); }
    // --- Markdown (CommonMark and GitHub's tables, task lists, strikethrough, links), written for this app: the
    // result goes through mdClean, which keeps only plain formatting (no scripts, styles or event handlers) ---
    function mdRender(src, picUrl) {
        var refs = {}, slugs = {};
        var lines = String(src).replace(/\r\n?/g, '\n').replace(/\t/g, '    ').split('\n');
        // front matter (--- ... --- at the very top) is shown as a block of its own
        var front = '';
        if (lines[0] === '---') {
            var e = lines.indexOf('---', 1);
            if (e > 0) { front = '<pre class="fbx-md-front"><code>' + esc(lines.slice(1, e).join('\n')) + '</code></pre>'; lines = lines.slice(e + 1); }
        }
        // link definitions ([name]: url "title") may come after their use: collected first (not inside code)
        var fence = '';
        lines = lines.map(function (l) {
            var f = /^ {0,3}(`{3,}|~{3,})/.exec(l);
            if (f) { if (!fence) fence = f[1]; else if (l.trim().indexOf(fence) === 0 && /^[`~]+$/.test(l.trim())) fence = ''; return l; }
            if (fence) return l;
            var d = /^ {0,3}\[([^\]]+)\]:\s*<{0,1}([^\s>]+)>?(?:\s+(?:"([^"]*)"|'([^']*)'|\(([^)]*)\)))?\s*$/.exec(l);
            if (!d) return l;
            refs[d[1].toLowerCase().trim()] = { url: d[2], title: d[3] || d[4] || d[5] || '' };
            return null;
        }).filter(function (l) { return l !== null; });
        function heading(level, text) {
            var s = mdSlug(text) || 'section', k = s;
            for (var i = 1; slugs[k]; i++) k = s + '-' + i;
            slugs[k] = 1;
            return '<h' + level + ' id="md-' + esc(k) + '">' + inline(text) + '</h' + level + '>';
        }
        function link(bang, text, url, title) {
            var t = title ? ' title="' + esc(title) + '"' : '';
            return bang ? '<img src="' + esc(url) + '" alt="' + esc(text) + '"' + t + '>' : '<a href="' + esc(url) + '"' + t + '>' + inline(text) + '</a>';
        }
        function inline(s) {
            var keep = [];
            var put = function (h) { keep.push(h); return '\u0001' + (keep.length - 1) + '\u0002'; };
            s = s.replace(/\\([\\`*_{}\[\]()#+\-.!|~<>"'])/g, function (x, c) { return put(esc(c)); });
            s = s.replace(/(`+)([\s\S]*?[^`])\1(?!`)/g, function (x, t, c) { return put('<code>' + esc(c.replace(/\n/g, ' ').replace(/^ ([\s\S]*) $/, '$1')) + '</code>'); });
            s = s.replace(/<((?:https?|ftp):\/\/[^\s<>]+)>/gi, function (x, u) { return put('<a href="' + esc(u) + '">' + esc(u) + '</a>'); });
            s = s.replace(/<([\w.+-]+@[\w-]+(?:\.[\w-]+)+)>/g, function (x, u) { return put('<a href="mailto:' + esc(u) + '">' + esc(u) + '</a>'); });
            s = s.replace(/(!?)\[((?:[^\[\]]|\[[^\[\]]*\])*)\]\(\s*<{0,1}([^\s<>()]*(?:\([^\s()]*\)[^\s<>()]*)*)>?(?:\s+(?:"([^"]*)"|'([^']*)'|\(([^)]*)\)))?\s*\)/g,
                function (x, bang, text, url, t1, t2, t3) { return put(link(bang, text, url, t1 || t2 || t3 || '')); });
            s = s.replace(/(!?)\[((?:[^\[\]]|\[[^\[\]]*\])*)\]\s?\[([^\]]*)\]/g, function (x, bang, text, ref) {
                var r = refs[(ref || text).toLowerCase().trim()];
                return r ? put(link(bang, text, r.url, r.title)) : x;
            });
            s = s.replace(/(!?)\[([^\[\]]+)\](?![(\[])/g, function (x, bang, text) {
                var r = refs[text.toLowerCase().trim()];
                return r ? put(link(bang, text, r.url, r.title)) : x;
            });
            s = s.replace(/<!--[\s\S]*?-->|<\/?[a-zA-Z][\w-]*(?:\s+[^<>]*?)?\/?>/g, function (x) { return put(x); });   // HTML: cleaned by mdClean
            s = esc(s);
            // web addresses on their own become links (kept whole: an _ or * in them is not emphasis)
            s = s.replace(/(^|[\s(])((?:https?:\/\/|www\.)[^\s<\u0001]*[^\s<\u0001.,:;"')\]!?])/g, function (x, pre, u) {
                return pre + put('<a href="' + (/^www\./.test(u) ? 'https://' : '') + u + '">' + u + '</a>');
            });
            s = s.replace(/(^|[^\w])(\*\*|__)(?=\S)([\s\S]*?\S)\2(?!\w)/g, '$1<strong>$3</strong>');
            s = s.replace(/\*\*(?=\S)([\s\S]*?\S)\*\*/g, '<strong>$1</strong>');
            s = s.replace(/~~(?=\S)([\s\S]*?\S)~~/g, '<del>$1</del>');
            s = s.replace(/(^|[^\w*])\*(?=[^\s*])([\s\S]*?[^\s*])\*(?!\*)/g, '$1<em>$2</em>');
            s = s.replace(/(^|[^\w])_(?=\S)([\s\S]*?\S)_(?!\w)/g, '$1<em>$2</em>');
            s = s.replace(/(?: {2,}|\\)\n/g, '<br>\n');
            for (var guard = 0; guard < 5 && /\u0001\d+\u0002/.test(s); guard++) s = s.replace(/\u0001(\d+)\u0002/g, function (x, k) { return keep[+k]; });
            return s;
        }
        var LIST = /^( {0,3})([-*+]|\d{1,9}[.)])( +|$)(.*)$/;
        function startsBlock(l) {
            return /^ {0,3}(`{3,}|~{3,}|#{1,6}(\s|$)|>)/.test(l) || /^ {0,3}([-*_])(\s*\1){2,}\s*$/.test(l) || LIST.test(l);
        }
        function cells(row) {
            row = row.trim().replace(/^\|/, '').replace(/\|$/, '');
            var out = [], cur = '', code = false;
            for (var i = 0; i < row.length; i++) {
                var c = row.charAt(i);
                if (c === '\\' && row.charAt(i + 1) === '|') { cur += '|'; i++; continue; }
                if (c === '`') code = !code;
                if (c === '|' && !code) { out.push(cur.trim()); cur = ''; continue; }
                cur += c;
            }
            out.push(cur.trim());
            return out;
        }
        function blocks(ls) {
            var out = [], i = 0, para = [];
            var flush = function () { if (para.length) { out.push('<p>' + inline(para.join('\n').trim()) + '</p>'); para = []; } };
            while (i < ls.length) {
                var l = ls[i], m;
                if (/^\s*$/.test(l)) { flush(); i++; continue; }
                if ((m = /^( {0,3})(`{3,}|~{3,})\s*([^\s`]*)[^`]*$/.exec(l))) {
                    flush();
                    var f = m[2], code = [], ind = m[1].length;
                    i++;
                    while (i < ls.length && !(new RegExp('^ {0,3}' + (f.charAt(0) === '`' ? '`' : '~') + '{' + f.length + ',}\\s*$').test(ls[i]))) {
                        code.push(ls[i].replace(new RegExp('^ {0,' + ind + '}'), ''));
                        i++;
                    }
                    i++;
                    var lang = m[3].replace(/[^\w+#.-]/g, '');
                    out.push('<pre>' + (lang ? '<span class="fbx-md-lang">' + esc(lang) + '</span>' : '') + '<code' + (lang ? ' class="language-' + esc(lang.replace(/[^\w-]/g, '')) + '"' : '') + '>' + esc(code.join('\n')) + '</code></pre>');
                    continue;
                }
                if (!para.length && /^ {4}/.test(l)) {
                    flush();
                    var ic = [];
                    while (i < ls.length && (/^ {4}/.test(ls[i]) || /^\s*$/.test(ls[i]))) ic.push(ls[i++].slice(4));
                    while (ic.length && /^\s*$/.test(ic[ic.length - 1])) ic.pop();
                    out.push('<pre><code>' + esc(ic.join('\n')) + '</code></pre>');
                    continue;
                }
                if ((m = /^ {0,3}(#{1,6})(?:\s+(.*?))?\s*$/.exec(l))) {
                    flush();
                    out.push(heading(m[1].length, (m[2] || '').replace(/\s+#+\s*$/, '').replace(/^#+$/, '')));
                    i++;
                    continue;
                }
                if (para.length && /^ {0,3}(=+|-+)\s*$/.test(l)) {
                    out.push(heading(l.trim().charAt(0) === '=' ? 1 : 2, para.join(' ').trim()));
                    para = [];
                    i++;
                    continue;
                }
                if (/^ {0,3}([-*_])(\s*\1){2,}\s*$/.test(l)) { flush(); out.push('<hr>'); i++; continue; }
                if (/^ {0,3}>/.test(l)) {
                    flush();
                    var q = [];
                    while (i < ls.length && !/^\s*$/.test(ls[i]) && (/^ {0,3}>/.test(ls[i]) || !startsBlock(ls[i]))) { q.push(ls[i].replace(/^ {0,3}> ?/, '')); i++; }
                    // > [!NOTE] and friends (GitHub's alerts)
                    var al = q.length && /^\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*$/i.exec(q[0]);
                    if (al) out.push('<blockquote class="fbx-md-' + al[1].toLowerCase() + '"><p><strong>' + al[1].charAt(0) + al[1].slice(1).toLowerCase() + '</strong></p>' + blocks(q.slice(1)) + '</blockquote>');
                    else out.push('<blockquote>' + blocks(q) + '</blockquote>');
                    continue;
                }
                if ((m = LIST.exec(l)) && !(para.length && (m[4] === '' || (/\d/.test(m[2]) && parseInt(m[2], 10) !== 1)))) {
                    flush();
                    var ordered = /\d/.test(m[2]), start = ordered ? parseInt(m[2], 10) : 1, items = [], loose = false, endBlank = false;
                    while (i < ls.length) {
                        var lm = LIST.exec(ls[i]);
                        if (!lm || /\d/.test(lm[2]) !== ordered) break;
                        if (endBlank) loose = true;
                        var w = lm[3].length > 4 || lm[4] === '' ? 1 : lm[3].length;
                        var indent = lm[1].length + lm[2].length + w;
                        var item = [lm[4]], blank = false;
                        i++;
                        while (i < ls.length) {
                            var t = ls[i];
                            if (/^\s*$/.test(t)) { item.push(''); blank = true; i++; continue; }
                            var sp = /^ */.exec(t)[0].length;
                            if (sp >= indent) { if (blank) loose = true; item.push(t.slice(indent)); blank = false; i++; continue; }
                            if (blank || startsBlock(t)) break;
                            item.push(t.trim());
                            i++;
                        }
                        endBlank = false;
                        while (item.length && item[item.length - 1] === '') { item.pop(); endBlank = true; }
                        items.push(item);
                    }
                    out.push((ordered ? '<ol' + (start !== 1 ? ' start="' + start + '"' : '') + '>' : '<ul>') + items.map(function (it) {
                        var task = /^\[([ xX])\]\s+/.exec(it[0]), pre = '';
                        if (task) { it[0] = it[0].slice(task[0].length); pre = '<input type="checkbox" disabled' + (task[1] !== ' ' ? ' checked' : '') + '> '; }
                        var h = blocks(it);
                        if (!loose) h = h.replace(/^<p>([\s\S]*?)<\/p>/, '$1');
                        return '<li' + (task ? ' class="fbx-md-task"' : '') + '>' + pre + h + '</li>';
                    }).join('\n') + (ordered ? '</ol>' : '</ul>'));
                    continue;
                }
                if (l.indexOf('|') >= 0 && i + 1 < ls.length && /^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/.test(ls[i + 1]) && (ls[i + 1].indexOf('|') >= 0 || /^\s*\|/.test(l))) {
                    flush();
                    var head = cells(l), al2 = cells(ls[i + 1]).map(function (c) { return /^:-+:$/.test(c) ? 'center' : /-+:$/.test(c) ? 'right' : /^:-/.test(c) ? 'left' : ''; });
                    var cell = function (tag, c, k) { return '<' + tag + (al2[k] ? ' align="' + al2[k] + '"' : '') + '>' + inline(c) + '</' + tag + '>'; };
                    var rows = [];
                    i += 2;
                    while (i < ls.length && !/^\s*$/.test(ls[i]) && ls[i].indexOf('|') >= 0) rows.push(cells(ls[i++]));
                    out.push('<table><thead><tr>' + head.map(function (c, k) { return cell('th', c, k); }).join('') + '</tr></thead><tbody>' +
                        rows.map(function (r) { return '<tr>' + head.map(function (x, k) { return cell('td', r[k] || '', k); }).join('') + '</tr>'; }).join('') + '</tbody></table>');
                    continue;
                }
                if (!para.length && /^ {0,3}(<\/?[a-zA-Z][\w-]*(\s|\/?>|$)|<!--)/.test(l)) {
                    // a block of HTML, up to an empty line (cleaned by mdClean)
                    var hb = [];
                    while (i < ls.length && !/^\s*$/.test(ls[i])) hb.push(ls[i++]);
                    out.push(hb.join('\n'));
                    continue;
                }
                para.push(l.replace(/^ {1,3}/, ''));
                i++;
            }
            flush();
            return out.join('\n');
        }
        return mdClean(front + blocks(lines), picUrl);
    }
    // only plain formatting is kept: known tags and attributes; links to the web open in a new tab, links in the
    // file (#...) scroll to their heading, links to other files open them here; pictures of the location come
    // through dl.php. Scripts, styles, frames, forms and event handlers are dropped.
    var MD_TAGS = 'a abbr b blockquote br center code dd del details div dl dt em figcaption figure h1 h2 h3 h4 h5 h6 hr i img input ins kbd li mark ol p pre q s samp small span strike strong sub summary sup table tbody td tfoot th thead tr tt u ul var'.split(' ');
    var MD_DROP = 'script style iframe frame frameset object embed noscript template form textarea select button svg math link meta base title head audio video canvas'.split(' ');
    function mdClean(html, picUrl) {
        var doc = new DOMParser().parseFromString('<!doctype html><body>' + html + '</body>', 'text/html');
        var out = document.createDocumentFragment();
        var num = function (v) { return /^\d{1,5}%?$/.test(v || '') ? v : null; };
        (function walk(from, to) {
            Array.prototype.forEach.call(from.childNodes, function (nd) {
                if (nd.nodeType === 3) { to.appendChild(document.createTextNode(nd.nodeValue)); return; }
                if (nd.nodeType !== 1) return;
                var t = nd.tagName.toLowerCase();
                if (MD_DROP.indexOf(t) >= 0) return;
                if (MD_TAGS.indexOf(t) < 0) { walk(nd, to); return; }
                if (t === 'input' && (nd.getAttribute('type') || '').toLowerCase() !== 'checkbox') return;
                var e = document.createElement(t), g = function (a) { return nd.getAttribute(a); };
                if (g('title')) e.setAttribute('title', g('title'));
                if (/^(left|right|center|justify)$/i.test(g('align') || '') && /^(p|div|h[1-6]|td|th|img|table|tr)$/.test(t)) e.setAttribute('align', g('align').toLowerCase());
                if (t === 'a') {
                    var h = (g('href') || '').trim();
                    if (/^#/.test(h)) { e.setAttribute('href', '#'); e.setAttribute('data-anchor', h.slice(1)); }
                    else if (/^(https?:|mailto:|ftp:)/i.test(h)) { e.setAttribute('href', h); e.setAttribute('target', '_blank'); e.setAttribute('rel', 'noopener noreferrer'); }
                    else if (h && !/^[a-z][\w+.-]*:/i.test(h) && !/^\/\//.test(h)) { e.setAttribute('href', '#'); e.setAttribute('data-mdlink', h); e.setAttribute('title', h); }
                } else if (t === 'img') {
                    var s = (g('src') || '').trim(), u = '';
                    if (/^https?:\/\//i.test(s) || /^data:image\/(png|jpe?g|gif|webp|svg\+xml)[;,]/i.test(s)) u = s;
                    else if (s && !/^[a-z][\w+.-]*:/i.test(s) && !/^\/\//.test(s)) u = picUrl(s);
                    if (!u) { if (g('alt')) to.appendChild(document.createTextNode(g('alt'))); return; }
                    e.setAttribute('src', u);
                    e.setAttribute('referrerpolicy', 'no-referrer');
                    e.setAttribute('loading', 'lazy');
                    if (g('alt')) e.setAttribute('alt', g('alt'));
                    if (num(g('width'))) e.setAttribute('width', g('width'));
                    if (num(g('height'))) e.setAttribute('height', g('height'));
                } else if (t === 'td' || t === 'th') {
                    if (/^\d{1,3}$/.test(g('colspan') || '')) e.setAttribute('colspan', g('colspan'));
                    if (/^\d{1,3}$/.test(g('rowspan') || '')) e.setAttribute('rowspan', g('rowspan'));
                } else if (t === 'ol') {
                    if (/^\d{1,9}$/.test(g('start') || '')) e.setAttribute('start', g('start'));
                } else if (t === 'details') {
                    if (nd.hasAttribute('open')) e.setAttribute('open', '');
                } else if (t === 'input') {
                    e.setAttribute('type', 'checkbox');
                    e.disabled = true;
                    if (nd.hasAttribute('checked')) { e.setAttribute('checked', ''); e.checked = true; }
                } else if (/^h[1-6]$/.test(t)) {
                    if (/^md-[\wÀ-￿-]+$/.test(g('id') || '')) e.setAttribute('id', g('id'));
                }
                var c = g('class') || '';
                if (/^(language-[\w-]+|fbx-md-[\w-]+)$/.test(c)) e.className = c;
                walk(nd, e);
                to.appendChild(e);
            });
        })(doc.body, out);
        return out;
    }
    // CSV / TSV as a table (the first row as its heading); a CSV with more ; than , per line is read with ;
    function csvHtml(text, tab) {
        var first = text.split('\n')[0] || '';
        var sep = tab ? '\t' : (first.split(';').length > first.split(',').length ? ';' : ',');
        var rows = [], row = [], f = '', q = false, MAX = 5000;
        for (var i = 0; i < text.length && rows.length <= MAX; i++) {
            var c = text.charAt(i);
            if (q) {
                if (c === '"') { if (text.charAt(i + 1) === '"') { f += '"'; i++; } else q = false; }
                else f += c;
            } else if (c === '"' && f === '') q = true;
            else if (c === sep) { row.push(f); f = ''; }
            else if (c === '\n' || c === '\r') {
                if (c === '\r' && text.charAt(i + 1) === '\n') i++;
                row.push(f); f = ''; rows.push(row); row = [];
            } else f += c;
        }
        if (f !== '' || row.length) { row.push(f); rows.push(row); }
        if (!rows.length) return '<div class="fbx-hint">(empty)</div>';
        var cut = rows.length > MAX;
        if (cut) rows = rows.slice(0, MAX);
        var cols = rows.reduce(function (a, r) { return Math.max(a, r.length); }, 0);
        var td = function (tag, r) { var h = ''; for (var k = 0; k < cols; k++) h += '<' + tag + '>' + esc(r[k] === undefined ? '' : r[k]) + '</' + tag + '>'; return h; };
        return '<div class="fbx-csv"><table><thead><tr><th class="fbx-r">#</th>' + td('th', rows[0]) + '</tr></thead><tbody>' +
            rows.slice(1).map(function (r, k) { return '<tr><td class="fbx-r">' + (k + 1) + '</td>' + td('td', r) + '</tr>'; }).join('') + '</tbody></table>' +
            (cut ? '<div class="fbx-hint" style="padding:8px">The first ' + MAX + ' rows are shown: Text shows all of it.</div>' : '') + '</div>';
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
            var dlg = modal({ title: 'Edit: ' + name, size: 'ved', resizable: true, enter: false,
                headLeft: '<label class="fbx-wrapl"><input type="checkbox" id="fbx-ewrap"' + (S.wrap !== false ? ' checked' : '') + '> Word wrap</label>',
                body: '<div class="fbx-ed"><div class="fbx-gut" aria-hidden="true"></div><textarea class="fbx-edit" spellcheck="false" autofocus></textarea></div><div class="fbx-mirror" aria-hidden="true"></div>' +
                    '<div class="fbx-hint" id="fbx-es">Ctrl+S saves. Esc closes.</div>',
                buttons: [{ label: 'Close', value: null }, { label: 'Save', cls: 'fbx-pri', action: function (m) { save(m, false); return false; } }],
                init: function (m) { var ta = m.querySelector('textarea'); ta.value = orig; ta.addEventListener('keydown', function (e) {
                    if (e.key === 'Tab' && !e.shiftKey) { e.preventDefault(); var s = ta.selectionStart; ta.setRangeText('\t', s, ta.selectionEnd, 'end'); }
                }); },
                onKey: function (e) { if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); save(dlg.el, false); } },
                beforeClose: function () {
                    var ta = dlg.el.querySelector('textarea');
                    return !ta || ta.value === orig || window.confirm('Close without saving your changes?');
                } });
            lineNumbers(dlg.el);
        });
    }
    // the editor's line numbers: one per line, as tall as the line is with word wrap (measured on a hidden copy)
    function lineNumbers(m) {
        var ta = m.querySelector('textarea'), gut = m.querySelector('.fbx-gut'), mir = m.querySelector('.fbx-mirror'), wrap = m.querySelector('#fbx-ewrap'), t = 0;
        var draw = function () {
            var lines = ta.value.split('\n'), on = S.wrap !== false;
            ta.setAttribute('wrap', on ? 'soft' : 'off');
            if (!on || lines.length > 20000) {
                gut.innerHTML = '';
                gut.textContent = lines.map(function (l, i) { return i + 1; }).join('\n');
            } else {
                var cs = getComputedStyle(ta);
                mir.style.width = (ta.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight)) + 'px';
                mir.innerHTML = lines.map(function (l) { return '<div>' + (esc(l) || '&#8203;') + '</div>'; }).join('');
                var hs = Array.prototype.map.call(mir.children, function (x) { return x.getBoundingClientRect().height; });
                mir.innerHTML = '';
                gut.innerHTML = hs.map(function (h, i) { return '<div style="height:' + h + 'px">' + (i + 1) + '</div>'; }).join('');
            }
            gut.style.minWidth = (String(lines.length).length + 2) + 'ch';
            gut.scrollTop = ta.scrollTop;
        };
        var later = function () { clearTimeout(t); t = setTimeout(draw, 120); };
        ta.addEventListener('input', later);
        ta.addEventListener('scroll', function () { gut.scrollTop = ta.scrollTop; });
        wrap.addEventListener('change', function () { S.wrap = wrap.checked; draw(); });
        if (window.ResizeObserver) new ResizeObserver(later).observe(ta);
        draw();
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
            refreshAll();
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
    var pollSeq = 0;
    function pollJobs(soon) {
        clearTimeout(pollT);
        var my = ++pollSeq;                             // one loop: an answer to an older call ends there
        api('jobs').then(function (r) {
            if (my !== pollSeq) return;
            if (!r.ok) { if (r.busy) pollT = setTimeout(pollJobs, 20000); return; }
            var was = S.jobs.filter(function (j) { return j.state === 'running' || j.state === 'queued'; }).map(function (j) { return j.id; });
            S.jobs = r.jobs;
            var running = S.jobs.filter(function (j) { return j.state === 'running' || j.state === 'queued'; });
            S.jobs.forEach(function (j) {
                if (was.indexOf(j.id) >= 0 && running.indexOf(j) < 0) {
                    refreshAll();
                    if (j.state === 'failed') alertBox(j.label + ': finished with problems', j.errors.join('\n'));
                }
            });
            drawJob();
            if (running.length) pollT = setTimeout(pollJobs, 2000);
        });
        if (soon) refreshAll();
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
        if (j.op === 'wget' && !j.bytes) {
            el.innerHTML = '<span class="fbx-bar"><i style="width:0"></i></span><span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(j.label) + ': ' + fmtSize(j.bytesDone || 0, false) + ' so far</span>' +
                '<button type="button" class="fbx-linkbtn" data-stop="' + esc(j.id) + '">Stop</button>';
            return;
        }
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
    function settingsDlg(page) {
        var s = S.set, f = s.font || { family: '', style: 'regular', size: 13 }, colors = s.colors !== false, th = theme();
        var colBox = COLS.slice(2).map(function (c) { return '<label><input type="checkbox" data-col="' + c.k + '"' + (s.columns[c.k] ? ' checked' : '') + '> ' + c.label + '</label>'; }).join('');
        var opt = function (v, cur, label) { return '<option value="' + esc(v) + '"' + (v === cur ? ' selected' : '') + '>' + esc(label) + '</option>'; };
        var fams = installedFonts().slice();
        if (f.family && fams.indexOf(f.family) < 0) fams.push(f.family);
        var famOpts = function (list) { return opt('', f.family, 'Default (as the dashboard)') + list.map(function (n) { return opt(n, f.family, n); }).join(''); };
        var sizes = [9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 20, 22, 24];
        var sw = function (id, on) { return '<span class="fbx-switch" data-sw="' + id + '"><button type="button" data-v="1" aria-pressed="' + on + '">ON</button><button type="button" data-v="0" aria-pressed="' + !on + '">OFF</button></span>'; };
        var col = function (k, label, tip, first) { return '<span class="fbx-cl' + (first ? ' fbx-cl1' : '') + '"' + (tip ? ' title="' + tip + '"' : '') + '>' + label + '</span><button type="button" class="fbx-cpick" data-th="' + k + '" data-v="' + esc(th[k]) + '" aria-haspopup="listbox" aria-expanded="false"><i style="background:' + esc(th[k]) + '"></i><span>' + esc(colName(th[k])) + '</span><b>▾</b></button>'; };
        var tchk = function (k, label) { return '<label><input type="checkbox" data-thb="' + k + '"' + (th[k] ? ' checked' : '') + '> ' + label + '</label>'; };
        var pCols = '<div data-fp="cols" class="fbx-fpage">' +
            '<div class="fbx-sec">Columns</div><div class="fbx-cols"><label class="fbx-dim"><input type="checkbox" checked disabled> Name</label><label class="fbx-dim"><input type="checkbox" checked disabled> Ext</label>' + colBox + '</div>' +
            (docked() ? '<div class="fbx-hint">In the dashboard pane only Name and Ext are shown, as it is narrow. The other columns show in Floating and Full screen.</div>' : '') +
            '<div class="fbx-hint">Drag the edge of a column header to change its width. <button type="button" class="fbx-btn fbx-left" id="fbx-rw" style="height:auto">Reset widths</button></div>' +
            '<div class="fbx-sec">Files</div>' +
            '<label><input type="checkbox" id="fbx-s-hidden"' + (s.hidden ? ' checked' : '') + '> Show hidden files (names starting with a dot' + (S.locs.some(function (l) { return l.kind === 'root'; }) ? '; and Root, the whole system' : '') + ')</label>' +
            '<label><input type="checkbox" id="fbx-s-ff"' + (s.foldersFirst ? ' checked' : '') + '> Folders first</label></div>';
        var box = function (title, body, id, right) { return '<div class="fbx-box"' + (id ? ' id="' + id + '"' : '') + '><div class="fbx-boxt">' + title + '</div>' + (right ? '<div class="fbx-boxr">' + right + '</div>' : '') + body + '</div>'; };
        var pStyle = '<div data-fp="style" class="fbx-fpage fbx-off">' +
            '<div class="fbx-scols">' +
            box('List', '<div class="fbx-field">' +
                '<span>Sizes</span><select id="fbx-s-sizes" style="justify-self:start">' + opt('short', s.sizes, 'Short (5.8 GB)') + opt('exact', s.sizes, 'Exact (6 203 355 136)') + '</select>' +
                '<span>Dates</span><select id="fbx-s-dates" style="justify-self:start">' + opt('iso', s.dates, '2026-12-03 14:10') + opt('dmy', s.dates, '03/12/2026 14:10') + opt('mdy', s.dates, '12/03/2026 14:10') + opt('long', s.dates, '3 Dec 2026, 14:10') + '</select>' +
                '<span>Row height</span><select id="fbx-s-rows" style="justify-self:start">' + opt('compact', s.rows, 'Compact') + opt('normal', s.rows, 'Normal') + opt('large', s.rows, 'Large') + '</select>' +
                '</div>') +
            box('Font', '<div class="fbx-field">' +
                '<span>Family</span><div class="fbx-row2"><select id="fbx-s-ff2" style="flex:1;min-width:0">' + famOpts(fams) + '</select>' +
                    (window.queryLocalFonts && window.isSecureContext ? '<button type="button" class="fbx-btn" id="fbx-s-allf" title="Asks the browser for every font on this computer">All fonts...</button>' : '') + '</div>' +
                '<span>Style</span><select id="fbx-s-fst" style="justify-self:start">' + opt('regular', f.style, 'Regular') + opt('bold', f.style, 'Bold') + opt('italic', f.style, 'Italic') + opt('bolditalic', f.style, 'Bold italic') + '</select>' +
                '<span>Size</span><select id="fbx-s-fsz" style="justify-self:start">' + sizes.map(function (n) { return '<option value="' + n + '"' + (n === f.size ? ' selected' : '') + '>' + n + '</option>'; }).join('') + '</select>' +
                '</div>') +
            '</div>' +
            '<div class="fbx-slay">' +
            box('Colours', '<div class="fbx-cg4">' + col('text', 'Text') + col('cursor', 'Cursor') + col('bg', 'Background') + col('cursorText', 'Cursor text') +
                col('bg2', 'Background 2') + col('border', 'Cursor border') + col('mark', 'Mark (ticked) text') + col('inCursor', 'Inactive cursor') +
                col('markBg', 'Mark background') + col('inMark', 'Inactive mark') + '</div>') +
            box('Cursor and marks', '<div class="fbx-cg2">' + tchk('frame', 'Use frame cursor') + tchk('inverted', 'Use inverted selection') +
                tchk('useBorder', 'Cursor border (with a filled cursor)') + tchk('inactiveSel', 'Use inactive selection colours') + '</div>' +
                '<label class="fbx-crow2"><span>Inactive panel brightness</span><input type="range" id="fbx-s-dim" min="40" max="100" step="5" value="' + th.dim + '"></label>') +
            box('Current path', '<div class="fbx-cg4">' + col('pText', 'Text') + col('pBg', 'Background') + col('pInText', 'Inactive text') + col('pInBg', 'Inactive background') + '</div>') +
            box('File type colours', '<div class="fbx-cg4 fbx-tg"><span class="fbx-switch fbx-vert" id="fbx-s-col" title="ON: the names in these colours, over the text colour. OFF: the text colour only."><button type="button" data-v="1" aria-pressed="' + colors + '">ON</button><button type="button" data-v="0" aria-pressed="' + !colors + '">OFF</button></span>' +
                col('kExe', 'Programs', '', 1) + col('kScript', 'Scripts') + col('kMedia', 'Media', 'Pictures, video and sound', 1) + col('kDoc', 'Documents') + '</div>', 'fbx-s-types') +
            box('Preview', '<div class="fbx-tpv" id="fbx-s-pv"></div>', 'fbx-s-pvbox') +
            box('Presets', '<button type="button" class="fbx-btn" data-preset="def">System default</button><button type="button" class="fbx-btn" data-preset="dc">Nostalgic theme</button>', 'fbx-s-psbox') +
            '</div>' +
            '</div>';
        var pBeh = '<div data-fp="beh" class="fbx-fpage fbx-off">' +
            '<div class="fbx-field">' +
            '<span>Start in</span><select id="fbx-s-start" style="justify-self:start">' + opt('last', s.start, 'The last folder I used') + S.locs.map(function (l) { return opt(l.id, s.start, l.label); }).join('') + '</select>' +
            '<span>Double-click a file</span><select id="fbx-s-dbl" style="justify-self:start">' + opt('view', s.dblclick, 'View it (F3)') + opt('download', s.dblclick, 'Download it') + opt('tick', s.dblclick, 'Tick it') + '</select>' +
            '</div>' +
            '<label><input type="checkbox" id="fbx-s-one"' + (s.oneClick ? ' checked' : '') + '> Open folders with one click (folder names look like links; files are not affected)</label>' +
            box('Warnings',
                WARNS.map(function (w) { var on = !(s.warn && s.warn[w[0]] === false); return '<div class="fbx-wrow"><span>' + esc(w[1]) + '</span>' + sw('w-' + w[0], on) + '</div>'; }).join('') +
                '<div class="fbx-wrow fbx-wall"><span><b>All warnings</b></span>' + sw('w-all', s.warnAll !== false) + '</div>', 'fbx-s-warns') +
            (S.me.realAdmin ? box('Other users (not administrators)',
                '<div class="fbx-field"><span>May browse</span><select id="fbx-s-others" style="justify-self:start">' +
                    opt('shares', S.me.others, 'only their shares') + opt('volumes', S.me.others, 'their shares and the volumes, as Linux allows') +
                    opt('system', S.me.others, 'their shares and the whole system, as Linux allows') + '</select></div>' +
                '<div class="fbx-hint">Outside their shares they see what their Linux account may see: folders they may not enter or files they may not read are refused with the reason, ' +
                    'as at a login of their own. The whole system also shows files every account may read (such as settings in /etc). For everyone, saved on the NAS.</div>', 'fbx-s-others-box') : '') +
            '</div>';
        var pages = [['cols', 'Columns'], ['style', 'Style'], ['beh', 'Behaviour']];
        var d = modal({ title: 'Panel settings', size: 'set',
            body: '<div class="fbx-ftabs" role="tablist">' + pages.map(function (p, i) { return '<button type="button" data-ft="' + p[0] + '" aria-pressed="' + (i === 0) + '">' + p[1] + '</button>'; }).join('') + '</div>' +
                '<div class="fbx-fpages fbx-spages">' + pCols + pStyle + pBeh + '</div><div class="fbx-clist" role="listbox" hidden></div><input type="color" id="fbx-s-cust" tabindex="-1" aria-hidden="true"><div class="fbx-hint">Saved for ' + esc(S.me.real) + ' only.</div>',
            beforeClose: function () { if (cl.open) { listClose(true); return false; } return true; },
            onKey: function (e) { listKey(e); },
            buttons: [{ label: 'Reset to defaults', cls: 'fbx-left', action: function () { resetSettings(); return true; } }, { label: 'Cancel', value: null }, { label: 'Save', cls: 'fbx-pri', action: function (m) {
                m.querySelectorAll('[data-col]').forEach(function (c) { s.columns[c.getAttribute('data-col')] = c.checked; });
                s.columns.ext = true;
                s.hidden = m.querySelector('#fbx-s-hidden').checked;
                s.foldersFirst = m.querySelector('#fbx-s-ff').checked;
                s.sizes = m.querySelector('#fbx-s-sizes').value;
                s.dates = m.querySelector('#fbx-s-dates').value;
                s.rows = m.querySelector('#fbx-s-rows').value;
                s.font = font(m);
                s.colors = colors;
                s.theme = readTheme(m);
                s.start = m.querySelector('#fbx-s-start').value;
                s.dblclick = m.querySelector('#fbx-s-dbl').value;
                s.oneClick = m.querySelector('#fbx-s-one').checked;
                s.warn = {};
                WARNS.forEach(function (w) { if (!swOn(m, 'w-' + w[0])) s.warn[w[0]] = false; });
                s.warnAll = swOn(m, 'w-all');
                var oth = m.querySelector('#fbx-s-others');
                if (oth && oth.value !== S.me.others) api('app_config', { others: oth.value }).then(function (r) { if (r.ok) { S.me.others = r.others; flash('Other users may now browse: ' + oth.options[oth.selectedIndex].text); if (S.as) start(true); } });
                saveSettings(true);
                $('fbx-hidden').setAttribute('aria-pressed', String(!!s.hidden));
                applyTheme();
                applyFont();
                drawLocs();
                renderAll();
            } }],
            onClick: function (e, m) {
                var swb = e.target.closest('[data-sw] [data-v]');
                if (swb) {
                    swb.parentNode.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === swb)); });
                    warnsDim(m);
                }
                var cp = e.target.closest('.fbx-cpick'), ci = e.target.closest('.fbx-ci');
                if (ci) { listPick(+ci.getAttribute('data-i')); return; }
                if (cp) { if (cl.open && cl.btn === cp) listClose(true); else listOpen(cp); return; }
                if (cl.open && !e.target.closest('.fbx-clist')) listClose(false);
                var t = e.target.closest('[data-ft]');
                if (t) showPage(t.getAttribute('data-ft'));
                if (e.target.id === 'fbx-rw') { s.widths = {}; saveSettings(true); renderAll(); e.target.textContent = 'Widths reset'; }
                var c = e.target.closest('#fbx-s-col [data-v]');
                if (c) { colors = c.getAttribute('data-v') === '1'; m.querySelectorAll('#fbx-s-col button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === c)); }); preview(m); }
                var ps = e.target.closest('[data-preset]');
                if (ps) { setTheme(m, ps.getAttribute('data-preset') === 'dc' ? THEME_DC : THEME0); preview(m); }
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
        function showPage(k) {
            var dlg = d.el.querySelector('.fbx-dlg'), w0 = dlg.offsetWidth, h0 = dlg.offsetHeight;
            d.el.querySelectorAll('[data-ft]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-ft') === k)); });
            d.el.querySelectorAll('[data-fp]').forEach(function (p) { p.classList.toggle('fbx-off', p.getAttribute('data-fp') !== k); });
            // grow or shrink to the new page smoothly, then let it size itself again
            clearTimeout(d.animT);
            dlg.classList.remove('fbx-anim');
            dlg.style.width = dlg.style.height = '';
            var w1 = dlg.offsetWidth, h1 = dlg.offsetHeight;
            if (!w0 || (w0 === w1 && h0 === h1) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            dlg.style.width = w0 + 'px'; dlg.style.height = h0 + 'px';
            void dlg.offsetWidth;
            dlg.classList.add('fbx-anim');
            dlg.style.width = w1 + 'px'; dlg.style.height = h1 + 'px';
            d.animT = setTimeout(function () { dlg.classList.remove('fbx-anim'); dlg.style.width = dlg.style.height = ''; }, 230);
        }
        function swOn(m, id) { return m.querySelector('[data-sw="' + id + '"] [data-v="1"]').getAttribute('aria-pressed') === 'true'; }
        function warnsDim(m) { m.querySelector('#fbx-s-warns').classList.toggle('fbx-alloff', !swOn(m, 'w-all')); }
        function font(m) { return { family: m.querySelector('#fbx-s-ff2').value, style: m.querySelector('#fbx-s-fst').value, size: +m.querySelector('#fbx-s-fsz').value }; }
        function readTheme(m) {
            var t = {};
            m.querySelectorAll('[data-th]').forEach(function (i) { t[i.getAttribute('data-th')] = i.getAttribute('data-v'); });
            m.querySelectorAll('[data-thb]').forEach(function (i) { t[i.getAttribute('data-thb')] = i.checked; });
            t.dim = +m.querySelector('#fbx-s-dim').value;
            return t;
        }
        function setTheme(m, t) {
            m.querySelectorAll('[data-th]').forEach(function (i) { paint(i, t[i.getAttribute('data-th')]); });
            m.querySelectorAll('[data-thb]').forEach(function (i) { i.checked = !!t[i.getAttribute('data-thb')]; });
            m.querySelector('#fbx-s-dim').value = t.dim;
        }
        // a small active and inactive panel, drawn with the chosen colours and font
        function preview(m) {
            var t = readTheme(m), x = font(m), rows = [['Holiday 2026', 'd', ''], ['Music', 'd', ''], ['readme.txt', 'f', 'doc'], ['photo.jpg', 'f', 'media'], ['song.mp3', 'f', 'media'], ['run.sh', 'f', 'script'], ['setup.bin', 'f', 'exe'], ['notes.zip', 'f', ''], ['report.pdf', 'f', 'doc']];
            var kc = { exe: t.kExe, script: t.kScript, media: t.kMedia, doc: t.kDoc };
            var one = function (active) {
                var h = '<div class="fbx-tpvp"><div class="fbx-tpvh" style="background:' + (active ? t.pBg : t.pInBg) + ';color:' + (active ? t.pText : t.pInText) + '">\\\\NAS\\Public</div>' +
                    '<div style="filter:brightness(' + (active ? 1 : t.dim / 100) + ')">';
                rows.forEach(function (r, i) {
                    var cur = i === 0, tick = i === 2, fg = t.text, bg = i % 2 ? t.bg2 : t.bg, sh = '';
                    if (colors && kc[r[2]]) fg = kc[r[2]];
                    if (tick) { if (t.inverted) { bg = t.mark; fg = t.bg; } else { bg = t.markBg; fg = active || !t.inactiveSel ? t.mark : t.inMark; } }
                    if (cur && active) {
                        if (t.frame) sh = 'box-shadow:inset 0 0 0 1px ' + t.cursor + ';';
                        else { bg = t.cursor; fg = t.cursorText; if (t.useBorder) sh = 'box-shadow:inset 0 0 0 1px ' + t.border + ';'; }
                    } else if (cur) {
                        if (t.inactiveSel) { bg = t.inCursor; fg = t.cursorText; } else sh = 'box-shadow:inset 2px 0 0 ' + t.inCursor + ';';
                    }
                    h += '<div class="fbx-tpvr" style="background:' + bg + ';color:' + fg + ';' + sh + (r[1] === 'd' ? 'font-weight:700;' : '') + '">' + (r[1] === 'd' ? FOLDER : FILE) + '<span>' + esc(r[0]) + '</span></div>';
                });
                return h + '</div></div>';
            };
            var pv = m.querySelector('#fbx-s-pv');
            pv.innerHTML = one(true) + one(false);
            pv.style.fontFamily = fontCss(x);
            pv.style.fontSize = x.size + 'px';
            pv.style.fontStyle = /italic/.test(x.style) ? 'italic' : 'normal';
            pv.querySelectorAll('.fbx-tpvr').forEach(function (r) { if (/bold/.test(x.style)) r.style.fontWeight = '700'; });
        }
        // the colour drop-downs: one list, opened under the button it belongs to
        var cl = { open: false, btn: null, i: 0, el: d.el.querySelector('.fbx-clist'), cust: d.el.querySelector('#fbx-s-cust') };
        function paint(b, v) {
            v = String(v).toLowerCase();
            b.setAttribute('data-v', v);
            b.querySelector('i').style.background = v;
            b.querySelector('span').textContent = colName(v);
            fitPickers();
        }
        // every colour drop-down as wide as the widest one, every colour label column as the widest label
        function fitPickers() {
            var w = 0, all = d.el.querySelectorAll('.fbx-cpick');
            all.forEach(function (b) { b.style.width = 'max-content'; w = Math.max(w, b.getBoundingClientRect().width); });
            all.forEach(function (b) { b.style.width = ''; });
            d.el.style.setProperty('--cpw', Math.max(140, Math.ceil(w) + 2) + 'px');
        }
        function fitWidths() {
            var lw = 0, pages = d.el.querySelector('.fbx-spages');
            pages.classList.add('fbx-meas');                 // every page measurable, the hidden ones out of the way
            d.el.querySelectorAll('.fbx-cl').forEach(function (l) { lw = Math.max(lw, l.scrollWidth); });
            d.el.style.setProperty('--clw', Math.ceil(lw) + 1 + 'px');
            fitPickers();
            // drop-downs that sit under each other: the widest sets the width of the others
            [['#fbx-s-start', '#fbx-s-dbl'], ['#fbx-s-sizes', '#fbx-s-dates', '#fbx-s-rows'], ['#fbx-s-fst', '#fbx-s-fsz']].forEach(function (g) {
                var els = g.map(function (q) { return d.el.querySelector(q); }).filter(Boolean), sw = 0;
                els.forEach(function (e) { e.style.width = ''; sw = Math.max(sw, e.getBoundingClientRect().width); });
                els.forEach(function (e) { e.style.width = Math.ceil(sw) + 'px'; });
            });
            pages.classList.remove('fbx-meas');
        }
        function listOpen(b) {
            if (cl.open) listClose(false);
            var v = b.getAttribute('data-v'), items = [['Custom...', '']].concat(STDCOLS);
            cl.btn = b; cl.open = true; cl.i = 0;
            STDCOLS.forEach(function (c, i) { if (c[1] === v) cl.i = i + 1; });
            cl.el.innerHTML = items.map(function (c, i) {
                return '<div class="fbx-ci" role="option" data-i="' + i + '"><i style="background:' + (c[1] || v) + '"></i><span>' + esc(c[0]) + '</span></div>';
            }).join('');
            cl.el.hidden = false;
            var r = b.getBoundingClientRect(), h = cl.el.offsetHeight, w = Math.max(r.width, 190);
            cl.el.style.width = w + 'px';
            cl.el.style.left = Math.max(4, Math.min(r.right - w, innerWidth - w - 4)) + 'px';
            cl.el.style.top = (r.bottom + h + 4 > innerHeight ? Math.max(4, r.top - h - 2) : r.bottom + 2) + 'px';
            listMark();
            b.setAttribute('aria-expanded', 'true');
            b.focus();
        }
        function listMark() {
            cl.el.querySelectorAll('.fbx-ci').forEach(function (x, i) { x.classList.toggle('fbx-on', i === cl.i); x.setAttribute('aria-selected', String(i === cl.i)); });
            var on = cl.el.querySelector('.fbx-ci.fbx-on');
            if (on) { var t = on.offsetTop, bt = t + on.offsetHeight; if (t < cl.el.scrollTop) cl.el.scrollTop = t; else if (bt > cl.el.scrollTop + cl.el.clientHeight) cl.el.scrollTop = bt - cl.el.clientHeight; }
        }
        function listClose(focus) {
            if (!cl.open) return;
            cl.open = false;
            cl.el.hidden = true;
            cl.btn.setAttribute('aria-expanded', 'false');
            if (focus) cl.btn.focus();
        }
        function listPick(i) {
            var b = cl.btn;
            listClose(true);
            if (i > 0) { paint(b, STDCOLS[i - 1][1]); preview(d.el); return; }
            cl.target = b;                                   // Custom...: the browser's own colour picker
            cl.cust.value = b.getAttribute('data-v');
            cl.cust.click();
        }
        function listKey(e) {
            var b = e.target.closest && e.target.closest('.fbx-cpick'), k = e.key, n = STDCOLS.length + 1;
            if (!cl.open) {
                if (b && (k === 'ArrowDown' || k === 'ArrowUp' || k === 'F4')) { e.preventDefault(); listOpen(b); }
                return;
            }
            if (k === 'ArrowDown') cl.i = Math.min(n - 1, cl.i + 1);
            else if (k === 'ArrowUp') cl.i = Math.max(0, cl.i - 1);
            else if (k === 'Home') cl.i = 0;
            else if (k === 'End') cl.i = n - 1;
            else if (k === 'PageDown') cl.i = Math.min(n - 1, cl.i + 7);
            else if (k === 'PageUp') cl.i = Math.max(0, cl.i - 7);
            else if (k === 'Enter' || k === ' ') { e.preventDefault(); listPick(cl.i); return; }
            else if (k === 'Tab') { listClose(false); return; }
            else if (k.length === 1) {                       // the first letter jumps to the next colour with it
                var l = k.toLowerCase();
                for (var j = 1; j <= STDCOLS.length; j++) { var x = (cl.i - 1 + j + STDCOLS.length) % STDCOLS.length; if (STDCOLS[x][0].charAt(0).toLowerCase() === l) { cl.i = x + 1; break; } }
            } else return;
            e.preventDefault();
            listMark();
        }
        cl.cust.addEventListener('input', function () { if (cl.target) { paint(cl.target, cl.cust.value); preview(d.el); } });
        d.el.querySelector('.fbx-db').addEventListener('scroll', function (e) { if (e.target !== cl.el) listClose(false); }, true);
        d.el.addEventListener('input', function (e) { if (e.target.matches('#fbx-s-dim')) preview(d.el); });
        d.el.addEventListener('change', function (e) { if (e.target.matches('[data-thb], #fbx-s-ff2, #fbx-s-fst, #fbx-s-fsz')) preview(d.el); });
        preview(d.el);
        warnsDim(d.el);
        fitWidths();
        // placed where the largest page fits on the screen; from then on it grows right and down from its top left corner
        (function () {
            var w = 0, h = 0, pages = d.el.querySelectorAll('[data-fp]');
            pages.forEach(function (p) {
                pages.forEach(function (q) { q.classList.toggle('fbx-off', q !== p); });
                w = Math.max(w, d.dlg.offsetWidth); h = Math.max(h, d.dlg.offsetHeight);
            });
            pages.forEach(function (q, i) { q.classList.toggle('fbx-off', i !== 0); });
            d.place((innerWidth - w) / 2, Math.max(8, (innerHeight - h) / 2));
        })();
        if (typeof page === 'string') showPage(page);
    }
    function resetSettings() {
        syncPanels();
        clearTimeout(SAVE.t); SAVE.set = null;
        api('settings', { settings: { window: S.set.window, float: S.set.float, last: S.set.last, panels: S.set.panels, dual: S.set.dual, favs: S.set.favs } })
            .then(function (r) { if (r.ok) { S.set = normSet(r.settings); applyTheme(); applyFont(); drawLocs(); renderAll(); } });
    }

    // --- find files (Alt+F7): Standard, Advanced and Results, like Double Commander ----------------------------
    function findDefaults() {
        return { depth: '-1', mask: '*', part: true, re: false, xdirs: '', xfiles: '', links: false, tOn: false, text: '', notc: false, cs: false, tre: false, hex: false,
            type: 'both', from: '', to: '', ageN: '', ageU: '86400', smin: '', smax: '', sU: '1048576', rights: '', owner: '' };
    }
    function findDlg() {
        if (!S.loc) return;
        var f = S.lastFind || findDefaults(), run = null, results = [], sort = { k: '', d: 1 }, cur = 0, ticked = {}, pollT = 0;
        var where = { loc: S.loc.id, path: S.path };
        var opt = function (v, cur0, label) { return '<option value="' + esc(v) + '"' + (String(v) === String(cur0) ? ' selected' : '') + '>' + esc(label) + '</option>'; };
        var chk = function (id, on, label) { return '<label><input type="checkbox" id="' + id + '"' + (on ? ' checked' : '') + '> ' + label + '</label>'; };
        var depths = [['-1', 'all (unlimited depth)'], ['0', 'current folder only']];
        for (var n = 1; n <= 10; n++) depths.push([String(n), n + ' level' + (n > 1 ? 's' : '')]);
        var box = function (title, body, cls) { return '<div class="fbx-box' + (cls ? ' ' + cls : '') + '"><div class="fbx-boxt">' + title + '</div>' + body + '</div>'; };
        // the owners to choose from: administrators get the NAS users; others the names they can see around them
        var ownerNames = function (cur) {
            var seen = {}, out = [];
            var add = function (u) { if (u && !seen[u]) { seen[u] = 1; out.push(u); } };
            if (S.me.admin && S.me.owners) S.me.owners.forEach(add);
            else { add(S.me.user); add('root'); (S.items || []).forEach(function (it) { add(it.o); }); }
            add('nobody'); add(cur);
            return out;
        };
        // rights as in Properties, each box with three states: any (a dash), set (ticked), not set (empty)
        var rightsBoxes = function (pat) {
            var who = ['Owner', 'Group', 'Others'], letters = 'rwxrwxrwx';
            return '<table class="fbx-rwx" id="ff-rwx"><tr><th>Rights</th><th></th><th>Read</th><th>Write</th><th>Execute</th></tr>' + who.map(function (w, r) {
                return '<tr><td></td><td>' + w + '</td>' + [0, 1, 2].map(function (c) {
                    var i = r * 3 + c, ch = (pat || '').charAt(i + 1), st = ch === letters.charAt(i) ? 'y' : ch === '-' ? 'n' : '?';
                    return '<td><input type="checkbox" data-rb="' + i + '" data-st="' + st + '"' + (st === 'y' ? ' checked' : '') + ' aria-label="' + w + ' ' + ['read', 'write', 'execute'][c] + '"></td>';
                }).join('') + '</tr>';
            }).join('') + '</table><div class="fbx-hint">Click a box: any (–), set (✓), not set (empty).</div>';
        };
        var here = { loc: where.loc, path: where.path };              // "Current path": the panel's folder when Find was opened
        var units = [['60', 'minutes'], ['3600', 'hours'], ['86400', 'days'], ['604800', 'weeks'], ['2592000', 'months'], ['31536000', 'years']];
        var sizes = [['1', 'bytes'], ['1024', 'KB'], ['1048576', 'MB'], ['1073741824', 'GB']];
        var cond = '<div data-fp="std" class="fbx-fpage"><div class="fbx-fcols"><div class="fbx-fcol">' +
            box('Folders', '<div class="fbx-field">' +
                '<span>Start in</span><div class="fbx-row2"><input type="text" id="ff-path" readonly style="flex:1" value="' + esc(placeLabel(here.loc, here.path)) + '" title="The current path - Browse... chooses another folder">' +
                    '<button type="button" class="fbx-btn" id="ff-browse">Browse...</button></div>' +
                '<span>Search subfolders</span><select id="ff-depth">' + depths.map(function (d) { return opt(d[0], f.depth, d[1]); }).join('') + '</select>' +
                '<span>Exclude subfolders</span><input type="text" id="ff-xdirs" value="' + esc(f.xdirs) + '" placeholder="for example: .git;node_modules" spellcheck="false">' +
                '<span></span>' + chk('ff-links', f.links, 'Follow links to folders') + '</div>') +
            box('Files', '<div class="fbx-field"><span>File mask</span><input type="text" id="ff-mask" value="' + esc(f.mask) + '" spellcheck="false" autofocus>' +
                '<span></span><div class="fbx-chk2">' + chk('ff-part', f.part, 'Part of the name') + chk('ff-re', f.re, 'Regular expression') + '</div>' +
                '<span>Exclude files</span><input type="text" id="ff-xfiles" value="' + esc(f.xfiles) + '" placeholder="for example: *.tmp;*.bak" spellcheck="false"></div>') +
            box('Find text in file', '<div class="fbx-field fbx-tf"><span class="fbx-swcell"><span class="fbx-switch fbx-vert" id="ff-tsw" title="Search the text inside the files">' +
                    '<button type="button" data-v="1" aria-pressed="' + !!f.tOn + '">ON</button><button type="button" data-v="0" aria-pressed="' + !f.tOn + '">OFF</button></span></span>' +
                '<input type="text" id="ff-text" value="' + esc(f.text) + '" spellcheck="false" placeholder="the text to find">' +
                '<div class="fbx-chk2">' + chk('ff-notc', f.notc, 'NOT containing the text') + chk('ff-cs', f.cs, 'Case sensitive') +
                chk('ff-tre', f.tre, 'Regular expression') + chk('ff-hex', f.hex, 'Hexadecimal') + '</div></div>', 'fbx-tbox') +
            '</div><div class="fbx-fcol">' +
            box('Properties', '<div class="fbx-field fbx-props"><span>Find</span><select id="ff-type">' + opt('both', f.type, 'files and folders') + opt('files', f.type, 'files only') + opt('dirs', f.type, 'folders only') + '</select>' +
                '<span>Modified from</span><input type="datetime-local" id="ff-from" value="' + esc(f.from) + '">' +
                '<span>Modified to</span><input type="datetime-local" id="ff-to" value="' + esc(f.to) + '">' +
                '<span>Not older than</span><div class="fbx-pair"><input type="number" id="ff-agen" min="0" value="' + esc(f.ageN) + '"><select id="ff-ageu">' + units.map(function (u) { return opt(u[0], f.ageU, u[1]); }).join('') + '</select></div>' +
                '<span>File size from</span><div class="fbx-pair3"><input type="number" id="ff-smin" min="0" step="any" value="' + esc(f.smin) + '"><span>to</span>' +
                    '<input type="number" id="ff-smax" min="0" step="any" value="' + esc(f.smax) + '"><select id="ff-su">' + sizes.map(function (u) { return opt(u[0], f.sU, u[1]); }).join('') + '</select></div>' +
                '<span>Owner</span><select id="ff-owner">' + opt('', f.owner, 'any') + ownerNames(f.owner).map(function (u) { return opt(u, f.owner, u); }).join('') + '</select>' +
                '<div class="fbx-rrow">' + rightsBoxes(f.rights) + '</div></div>' +
                '<div class="fbx-hint">Empty fields are not used. A file size only finds files.</div>') +
            '</div></div>' +
            '<div class="fbx-hint">Masks: * any characters, ? one character, several separated by ; (for example *.jpg;*.png). Names are matched without case. ' +
                'Text is searched in every file that matches, so a search with text takes longer.</div></div>';
        var res = '<div data-fp="res" class="fbx-fpage fbx-resp fbx-off">' +
            '<div class="fbx-fres" id="ff-res" tabindex="0"></div></div>';
        var body = '<div class="fbx-ftabs" role="tablist"><button type="button" data-ft="std" aria-pressed="true">Conditions</button>' +
            '<button type="button" data-ft="res" aria-pressed="false" hidden>Results <span id="ff-count"></span></button></div><div class="fbx-fpages">' + cond + res + '</div>' +
            '<div class="fbx-hint" id="ff-prog" style="min-height:1.5em"></div>';
        var d = modal({ title: 'Find files', size: 'find', enter: false, body: body,
            buttons: [{ label: 'New search', cls: 'fbx-left', action: function (m) { stop(); S.lastFind = null; d.close(); setTimeout(findDlg, 0); return false; } },
                { label: 'Copy paths', action: function () { copyResults(); return false; } },
                { label: 'Go to file', action: function () { goTo(); return false; } },
                { label: 'Stop', action: function () { stop(); return false; } },
                { label: 'Close', value: null },
                { label: 'Start', cls: 'fbx-pri', action: function (m) { startFind(m); return false; } }],
            onKey: function (e) {
                if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); startFind(d.el); }
                else if (e.target.id === 'ff-res') resKey(e);
            },
            onClick: function (e, m) {
                var t = e.target.closest('[data-ft]');
                if (t) showPage(t.getAttribute('data-ft'));
                if (e.target.id === 'ff-browse') {
                    folderPicker(pick.loc, pick.path, here).then(function (r) { if (r) setPick(r); });
                    return;
                }
                var h = e.target.closest('[data-fsort]');
                if (h) { var k = h.getAttribute('data-fsort'); sort = { k: k, d: sort.k === k ? -sort.d : 1 }; sortRes(); drawRes(); return; }
                var r = e.target.closest('[data-fr]');
                if (r) {
                    var i = +r.getAttribute('data-fr'), x = results[i];
                    if (e.shiftKey && x) { e.preventDefault(); openNewTab(x); return; }
                    cur = i;
                    if (e.target.tagName === 'INPUT') { if (ticked[i]) delete ticked[i]; else ticked[i] = 1; }
                    drawRes();
                    m.querySelector('#ff-res').focus();
                }
            },
            onClose: function () { stop(); } });
        d.el.querySelector('#ff-res').addEventListener('dblclick', function (e) { var r = e.target.closest('[data-fr]'); if (r && !e.shiftKey && e.target.tagName !== 'INPUT') { cur = +r.getAttribute('data-fr'); goTo(); } });
        // where to search: "Current path", a location's top, or a folder chosen with Browse...
        var pick = { loc: here.loc, path: here.path };
        function setPick(p) {
            pick = { loc: p.loc, path: p.path };
            d.el.querySelector('#ff-path').value = placeLabel(p.loc, p.path);
        }
        function showPage(k) {
            d.el.querySelectorAll('[data-ft]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-ft') === k)); });
            d.el.querySelectorAll('[data-fp]').forEach(function (p) { p.classList.toggle('fbx-off', p.getAttribute('data-fp') !== k); });
            if (k === 'res') d.el.querySelector('#ff-res').focus();
            buttons();
        }
        // Copy paths and Go to file on the Results page; Stop only while a search runs
        function buttons() {
            var onRes = d.el.querySelector('[data-ft=res]').getAttribute('aria-pressed') === 'true';
            d.el.querySelector('[data-b="1"]').hidden = !onRes;
            d.el.querySelector('[data-b="2"]').hidden = !onRes;
            d.el.querySelector('[data-b="3"]').hidden = !run;
        }
        function val(id) { return d.el.querySelector('#' + id).value; }
        // the rights boxes as a pattern for the search: ?rwx?????? (? = any)
        d.el.querySelectorAll('[data-rb]').forEach(function (b) { b.indeterminate = b.getAttribute('data-st') === '?'; });
        d.el.querySelector('#ff-rwx').addEventListener('click', function (e) {
            var b = e.target.closest('[data-rb]');
            if (!b) return;
            var st = { '?': 'y', y: 'n', n: '?' }[b.getAttribute('data-st')];
            b.setAttribute('data-st', st);
            b.checked = st === 'y';
            b.indeterminate = st === '?';
        });
        buttons();
        // Find text in file: ON / OFF, the fields under it usable only when ON
        function textOn() { return d.el.querySelector('#ff-tsw [data-v="1"]').getAttribute('aria-pressed') === 'true'; }
        function textState() {
            var on = textOn();
            d.el.querySelectorAll('#ff-text, #ff-notc, #ff-cs, #ff-tre, #ff-hex').forEach(function (x) { x.disabled = !on; });
            d.el.querySelector('.fbx-tbox').classList.toggle('fbx-offd', !on);
        }
        d.el.querySelector('#ff-tsw').addEventListener('click', function (e) {
            var b = e.target.closest('[data-v]');
            if (!b) return;
            this.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
            textState();
            if (textOn()) d.el.querySelector('#ff-text').focus();
        });
        textState();
        // the two columns of tick boxes (Files, Find text in file) line up: the first column as wide as its widest
        (function () {
            var w = 0;
            d.el.querySelectorAll('.fbx-chk2 > label:nth-child(odd)').forEach(function (l) { w = Math.max(w, l.getBoundingClientRect().width); });
            if (w) d.el.style.setProperty('--c2w', Math.ceil(w) + 'px');
        })();
        function rightsOf() {
            var p = '?', letters = 'rwxrwxrwx', any = true;
            d.el.querySelectorAll('[data-rb]').forEach(function (b) {
                var st = b.getAttribute('data-st'), i = +b.getAttribute('data-rb');
                p += st === 'y' ? letters.charAt(i) : st === 'n' ? '-' : '?';
                if (st !== '?') any = false;
            });
            return any ? '' : p;
        }
        function on(id) { return d.el.querySelector('#' + id).checked; }
        function form() {
            return { depth: val('ff-depth'), mask: val('ff-mask'), part: on('ff-part'), re: on('ff-re'), xdirs: val('ff-xdirs'), xfiles: val('ff-xfiles'), links: on('ff-links'),
                tOn: textOn(), text: val('ff-text'), notc: on('ff-notc'), cs: on('ff-cs'), tre: on('ff-tre'), hex: on('ff-hex'),
                type: val('ff-type'), from: val('ff-from'), to: val('ff-to'), ageN: val('ff-agen'), ageU: val('ff-ageu'), smin: val('ff-smin'), smax: val('ff-smax'), sU: val('ff-su'),
                rights: rightsOf(), owner: val('ff-owner') };
        }
        function startFind() {
            stop();
            f = form();
            S.lastFind = f;
            where = { loc: pick.loc, path: pick.path };
            var ts = function (v) { var t = v ? new Date(v).getTime() : 0; return t ? Math.floor(t / 1000) : 0; };
            var q = { loc: where.loc, path: where.path, depth: f.depth, mask: f.mask || '*', part: f.part, re: f.re, xdirs: f.xdirs, xfiles: f.xfiles, links: f.links,
                text: f.tOn ? f.text : '', notc: f.notc, cs: f.cs, tre: f.tre, hex: f.hex, type: f.type, from: ts(f.from), to: ts(f.to),
                newer: f.ageN ? Math.round(+f.ageN * +f.ageU) : 0, smin: f.smin === '' ? -1 : +f.smin * +f.sU, smax: f.smax === '' ? -1 : +f.smax * +f.sU,
                rights: f.rights, owner: f.owner };
            results = []; ticked = {}; cur = 0; sort = { k: '', d: 1 };
            drawRes();
            prog('Starting...');
            api('search_start', q).then(function (r) {
                if (!r.ok) { prog(''); return alertBox('Find files', r.error); }
                run = { id: r.id, next: 0, loc: where.loc };
                buttons();
                poll();
            });
        }
        function poll() {
            if (!run) return;
            var me = run;
            api('search_status', { id: me.id, from: me.next }).then(function (r) {
                if (run !== me) return;
                if (!r.ok) { prog(r.error); run = null; return; }
                me.next = r.next;
                r.results.forEach(function (x) { x.loc = me.loc; results.push(x); });
                if (sort.k) sortRes();
                drawRes();
                var done = r.state === 'done' || r.state === 'cancelled' || r.state === 'failed' || r.state === 'stalled';
                prog((done ? (r.state === 'cancelled' ? 'Stopped. ' : r.state === 'stalled' ? 'The search stopped answering. ' : 'Finished. ') : 'Searching... ') +
                    fmtSize(r.dirs, true) + ' folders, ' + fmtSize(r.files, true) + ' files looked at, ' + fmtSize(r.found, true) + ' found' +
                    (r.limit ? ' (the first 10 000 only)' : '') + (!done && r.current ? ' · ' + r.current : ''));
                if (done && me.next >= r.found) {
                    run = null;
                    buttons();
                    if (results.length) { if (r.state !== 'cancelled') showPage('res'); }       // finished: straight to the results
                    else if (r.state !== 'cancelled') prog('No match to the search parameters.');
                    return;
                }
                pollT = setTimeout(poll, done ? 100 : 700);
            });
        }
        function stop() {
            clearTimeout(pollT);
            if (run) { api('job_cancel', { id: run.id }); prog('Stopped.'); }
            run = null;
            if (d.el.querySelector('[data-b="3"]')) buttons();
        }
        function prog(t) { var p = d.el.querySelector('#ff-prog'); if (p) p.textContent = t; }
        function sortRes() {
            var k = sort.k, dd = sort.d, key = {
                name: function (x) { return x.n.toLowerCase(); }, path: function (x) { return (x.p + '/' + x.n).toLowerCase(); }, size: function (x) { return x.s; },
                date: function (x) { return x.m; }, tick: function (x) { return ticked[results.indexOf(x)] ? 0 : 1; }
            }[k];
            if (!key) return;
            var tk = {};
            var keep = results.map(function (x, i) { return { x: x, t: !!ticked[i], c: i === cur }; });
            keep.sort(function (a, b) { var p = key(a.x), q2 = key(b.x); return (p < q2 ? -1 : p > q2 ? 1 : 0) * dd; });
            results = keep.map(function (o) { return o.x; });
            keep.forEach(function (o, i) { if (o.t) tk[i] = 1; if (o.c) cur = i; });
            ticked = tk;
        }
        function drawRes() {
            var box = d.el.querySelector('#ff-res');
            if (!box) return;
            d.el.querySelector('#ff-count').textContent = results.length ? '(' + results.length + ')' : '';
            d.el.querySelector('[data-ft=res]').hidden = !results.length;     // the Results page only when something was found
            if (!results.length && d.el.querySelector('[data-ft=res]').getAttribute('aria-pressed') === 'true') showPage('std');
            var arrow = function (k) { return sort.k === k ? (sort.d > 0 ? ' ▲' : ' ▼') : ''; };
            var h = '<div class="fbx-fgrid"><div class="fbx-th"><button type="button" data-fsort="tick">✓' + arrow('tick') + '</button></div>' +
                [['name', 'Name'], ['path', 'Folder'], ['size', 'Size'], ['date', 'Modified']].map(function (c) {
                    return '<div class="fbx-th"><button type="button" data-fsort="' + c[0] + '"' + (c[0] === 'size' ? ' class="fbx-r"' : '') + '>' + c[1] + arrow(c[0]) + '</button></div>';
                }).join('');
            results.forEach(function (x, i) {
                h += '<div class="fbx-frow' + (i === cur ? ' fbx-cur' : '') + (ticked[i] ? ' fbx-tick' : '') + '" data-fr="' + i + '" style="display:contents">' +
                    '<div class="fbx-c"><input type="checkbox" tabindex="-1"' + (ticked[i] ? ' checked' : '') + ' aria-label="Tick"></div>' +
                    '<div class="fbx-n">' + (x.d ? FOLDER : FILE) + '<span>' + esc(x.n) + '</span></div><div>' + esc(placeLabel(x.loc, x.p)) + '</div>' +
                    '<div class="fbx-r">' + (x.d ? '&lt;DIR&gt;' : fmtSize(x.s)) + '</div><div>' + fmtDate(x.m) + '</div></div>';
            });
            if (!results.length) h += '<div class="fbx-empty" style="grid-column:1/-1">' + (run ? 'Nothing found yet.' : 'No results.') + '</div>';
            box.innerHTML = h + '</div>';
            var c = box.querySelector('.fbx-frow.fbx-cur');
            if (c && c.children[1]) {
                var cell = c.children[1], top = cell.offsetTop;
                if (top - 30 < box.scrollTop) box.scrollTop = top - 30;
                else if (top + cell.offsetHeight > box.scrollTop + box.clientHeight) box.scrollTop = top + cell.offsetHeight - box.clientHeight;
            }
        }
        function resKey(e) {
            var k = e.key, page = 10;
            if (k === 'ArrowDown') cur = Math.min(results.length - 1, cur + 1);
            else if (k === 'ArrowUp') cur = Math.max(0, cur - 1);
            else if (k === 'PageDown') cur = Math.min(results.length - 1, cur + page);
            else if (k === 'PageUp') cur = Math.max(0, cur - page);
            else if (k === 'Home') cur = 0;
            else if (k === 'End') cur = Math.max(0, results.length - 1);
            else if (k === ' ' || k === 'Insert') { if (results[cur]) { if (ticked[cur]) delete ticked[cur]; else ticked[cur] = 1; cur = Math.min(results.length - 1, cur + 1); } }
            else if (k === 'Enter') { goTo(); }
            else return;
            e.preventDefault();
            drawRes();
        }
        function chosen() { var t = Object.keys(ticked).map(Number).sort(function (a, b) { return a - b; }).map(function (i) { return results[i]; }); return t.length ? t : (results[cur] ? [results[cur]] : []); }
        function goTo() {
            var x = results[cur];
            if (!x) return;
            stop();
            d.close();
            go(x.loc, x.p, { focus: x.n });
        }
        function openNewTab(x) {
            var full = (x.p ? x.p + '/' : '') + x.n;
            if (x.d) window.open(BASE + 'index.php' + (S.as ? '?as=' + encodeURIComponent(S.as) : '') + '#' + encodeURIComponent(x.loc) + ':' + encodeURIComponent(full), '_blank', 'noopener');
            else window.open(BASE + 'dl.php?loc=' + encodeURIComponent(x.loc) + '&path=' + encodeURIComponent(x.p) + '&name=' + encodeURIComponent(x.n) + '&inline=1' + (S.as ? '&as=' + encodeURIComponent(S.as) : ''), '_blank', 'noopener');
        }
        function copyResults() {
            var list = chosen();
            if (!list.length) return;
            var t = list.map(function (x) {
                var l = locById(x.loc);
                if (S.me.admin && l && l.real) return (l.real === '/' ? '' : l.real) + '/' + (x.p ? x.p + '/' : '') + x.n;
                return '\\\\' + (S.me.host || 'NAS') + '\\' + (l ? l.label : x.loc) + (x.p ? '\\' + x.p.split('/').join('\\') : '') + '\\' + x.n;
            }).join('\n');
            copyText(t, function () { flash(list.length === 1 ? 'Copied: ' + t : 'Copied ' + list.length + ' paths'); });
        }
    }

    // --- properties (Alt+Enter) -------------------------------------------------------------------------------------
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
            onKey: function (e) { if (e.key === 'Enter' && e.altKey) { e.preventDefault(); d.close(); } } });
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
            var W = Math.min(Math.max(f.w, floatMin().w), vw - 10), H = Math.min(Math.max(f.h, floatMin().h), vh - 10);
            w.style.left = Math.max(0, Math.min(f.x, vw - W)) + 'px'; w.style.top = Math.max(0, Math.min(f.y, vh - H)) + 'px';
            w.style.width = W + 'px'; w.style.height = H + 'px';
        } else { w.style.left = w.style.top = w.style.width = w.style.height = ''; }
        S.set.window = mode;
        var modes = S.standalone ? [['docked', 'Page', 'dock'], ['floating', 'Floating', 'float'], ['full', 'Full screen', 'full']] : [['docked', 'Dashboard', 'dock'], ['floating', 'Floating', 'float'], ['full', 'Full screen', 'full']];
        $('fbx-modes').innerHTML = modes.map(function (m) { return '<button type="button" data-mode="' + m[0] + '" aria-pressed="' + (m[0] === mode) + '">' + svg(m[2], 14) + m[1] + '</button>'; }).join('');
        if (!nosave) saveSettings();
        renderAll();                                                      // the dashboard pane shows fewer columns
        setTimeout(scrollToCur, 0);
    }
    // the floating window's smallest size: everything still fits (the function keys in three rows), never more than the screen
    function floatMin() { return { w: Math.min(766, innerWidth - 10), h: Math.min(870, innerHeight - 10) }; }
    function dragFloat(e, resize) {
        if (S.set.window !== 'floating') return;
        if (!resize && e.target.closest('button, input, .fbx-seg, .fbx-user')) return;
        e.preventDefault();
        var w = $('fbx'), r = w.getBoundingClientRect(), x0 = e.clientX, y0 = e.clientY;
        var move = function (ev) {
            if (resize) { w.style.width = Math.max(floatMin().w, r.width + ev.clientX - x0) + 'px'; w.style.height = Math.max(floatMin().h, r.height + ev.clientY - y0) + 'px'; }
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
    function renderAll() { [0, 1].forEach(function (i) { if (i === 0 || S.dual) withPanel(i, function () { if (S.list) render(curName()); }); }); }
    // the keys of the list (also used from the quick filter box)
    function panelKey(e, fromQf) {
        var k = e.key, total = S.view.length + (S.path ? 1 : 0), page = Math.max(1, Math.floor($('fbx-list').clientHeight / rowMetrics().row) - 1), it = itemAt(S.cur);
        var ctrl = e.ctrlKey || e.metaKey, code = e.code || '';
        if (fromQf && k.length === 1 && !ctrl && !e.altKey) return false;
        if (k === 'ArrowDown') setCur(S.cur + 1);
        else if (k === 'ArrowUp') setCur(S.cur - 1);
        else if (k === 'PageDown') setCur(S.cur + page);
        else if (k === 'PageUp') setCur(S.cur - page);
        else if (k === 'Home' && !fromQf) setCur(0);
        else if (k === 'End' && !fromQf) setCur(total - 1);
        else if (k === 'Enter' && e.altKey) cmd('info');                    // properties, as in file managers
        else if (k === 'Enter') openItem(it, 'view');
        else if (k === 'Backspace' && !fromQf) goUp();
        else if (k === 'Tab' && !ctrl && !e.altKey && S.dual) { setActive(other()); $('fbx-panel').focus({ preventScroll: true }); }
        else if (k === 'ArrowLeft' && e.altKey) histGo(S.back, S.fwd);
        else if (k === 'ArrowRight' && e.altKey) histGo(S.fwd, S.back);
        else if ((k === 'ArrowLeft' || k === 'ArrowRight') && ctrl && S.dual) showInOther(k === 'ArrowLeft' ? 0 : 1);
        else if (k === 'F7' && e.altKey) findDlg();
        else if ((k === ' ' && !fromQf) || k === 'Insert') { if (it) toggleTick(it.n); setCur(S.cur + 1); }
        else if (code === 'NumpadAdd' || (k === '+' && !fromQf && !ctrl)) selectMask(true);
        else if (code === 'NumpadSubtract' || (k === '-' && !fromQf && !ctrl)) selectMask(false);
        else if (code === 'NumpadMultiply' || (k === '*' && !fromQf && !ctrl)) invertTicks();
        else if (ctrl && (k === 'a' || k === 'A') && !fromQf) {
            var all = S.view.every(function (x) { return S.ticked[x.n]; });
            S.ticked = {};
            if (!all) S.view.forEach(function (x) { S.ticked[x.n] = 1; });
            render(curName());
        }
        else if (ctrl && (k === 'r' || k === 'R')) refreshAll();
        else if (ctrl && e.shiftKey && (k === 'c' || k === 'C')) cmd('cpath');
        else if (ctrl && (k === 'c' || k === 'C') && !fromQf) cmd('copyc');
        else if (ctrl && (k === 'x' || k === 'X') && !fromQf) cmd('cut');
        else if (ctrl && (k === 'v' || k === 'V') && !fromQf) cmd('paste');
        else if (ctrl && (k === 'd' || k === 'D')) cmd('download');
        else if (k === 'ContextMenu' || (k === 'F10' && e.shiftKey)) {
            var row = $('fbx-grid').querySelectorAll('.fbx-row')[S.cur], rc = row && row.children[1] ? row.children[1].getBoundingClientRect() : $('fbx-list').getBoundingClientRect();
            ctxMenu(rc.left + 30, rc.bottom);
        }
        else if (k === 'Escape' && S.qf) qfClose(true);
        else if (k === 'Escape' && S.clip) { S.clip = null; render(curName()); }
        else if (k === 'F2') cmd('rename');
        else if (k === 'F3') cmd('view');
        else if (k === 'F4') cmd('edit');
        else if (k === 'F5') cmd('copy');
        else if (k === 'F6') cmd('move');
        else if (k === 'F7') cmd('mkdir');
        else if (k === 'F8' || (k === 'Delete' && !fromQf)) cmd('delete');
        else if (k === 'Escape' && S.set.window === 'full') setWindow('docked');
        else if (k.length === 1 && !ctrl && !e.altKey && !fromQf) qfOpen(k);
        else return false;
        return true;
    }
    function bindPanel(pi) {
        withPanel(pi, function () {
            var panel = $('fbx-panel'), grid = $('fbx-grid'), list = $('fbx-list'), tabs = $('fbx-tabs'), qfi = $('fbx-qfi');
            var act = function () { if (S.act !== pi) setActive(pi); };
            panel.addEventListener('mousedown', act, true);
            panel.addEventListener('focusin', act);
            $('fbx-back').innerHTML = svg('back'); $('fbx-fwd').innerHTML = svg('fwd'); $('fbx-up').innerHTML = svg('up');
            $('fbx-back').onclick = function () { histGo(S.back, S.fwd); };
            $('fbx-fwd').onclick = function () { histGo(S.fwd, S.back); };
            $('fbx-up').onclick = goUp;
            $('fbx-note').onclick = function (e) {
                var b = e.target.closest('[data-nk]');
                if (!b) return;
                var k = b.getAttribute('data-nk');
                if (b.hasAttribute('data-never')) { warnOff(k); flash('Warning off - you can switch it on again in Panel settings › Behaviour'); }
                else NOTEX[k + ':' + S.loc.id] = 1;
                renderAll();
            };
            $('fbx-path').onclick = function (e) { var b = e.target.closest('[data-p]'); if (b) { panel.focus({ preventScroll: true }); go(S.loc.id, b.getAttribute('data-p')); } };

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
                if (e.shiftKey && it) {                                   // Shift+click: open in a new browser tab
                    e.preventDefault();
                    if (it.d) window.open(BASE + 'index.php' + (S.as ? '?as=' + encodeURIComponent(S.as) : '') + '#' + encodeURIComponent(S.loc.id) + ':' + encodeURIComponent((S.path ? S.path + '/' : '') + it.n), '_blank', 'noopener');
                    else window.open(dlUrl([it.n], true), '_blank', 'noopener');
                    return;
                }
                setCur(i);
                if (e.target.tagName === 'INPUT' && it) { e.target.checked = !e.target.checked; toggleTick(it.n); }
                else if (S.set.oneClick && it && it.d && e.target.closest('.fbx-n span')) { openItem(it); return; }   // folder names as links
                if (!S.qf) panel.focus({ preventScroll: true });
            });
            grid.addEventListener('dblclick', function (e) {
                var i = rowIndex(e.target);
                if (i === null || e.shiftKey || e.target.tagName === 'INPUT') return;
                var it = itemAt(i);
                if (S.set.oneClick && it && it.d) return;
                openItem(it, S.set.dblclick);
            });
            grid.addEventListener('mousedown', function (e) {
                var h = e.target.closest('[data-rs]');
                if (!h) return;
                e.preventDefault();
                var k = h.getAttribute('data-rs'), cell = h.parentNode, w0 = cell.getBoundingClientRect().width, x0 = e.clientX;
                var mv = function (ev) {
                    S.set.widths[k] = Math.max(40, Math.round(w0 + ev.clientX - x0));
                    withPanel(pi, function () { grid.style.setProperty('--fbx-cols', colTemplate(shownCols(), rowMetrics(), docked())); });
                };
                var up = function () { document.removeEventListener('mousemove', mv); document.removeEventListener('mouseup', up); saveSettings(); renderAll(); };
                document.addEventListener('mousemove', mv); document.addEventListener('mouseup', up);
            });
            list.addEventListener('contextmenu', function (e) {
                e.preventDefault();
                act();
                if (e.target.closest('.fbx-th')) { colMenu(e.clientX, e.clientY); return; }
                var i = rowIndex(e.target);
                if (i !== null && i >= 0) {
                    var it = itemAt(i);
                    if (it && !S.ticked[it.n] && tickedNames().length) { S.ticked = {}; render(it.n); }        // right-click on an unticked row: that row
                    else setCur(i);
                }
                ctxMenu(e.clientX, e.clientY, i === null || i < 0);         // below the rows: only what is for the folder (Paste)
            });
            list.addEventListener('scroll', function () { menuClose(true); });

            // tabs
            tabs.addEventListener('click', function (e) {
                act();
                var x = e.target.closest('[data-tclose]');
                if (x) { closeTab(+x.getAttribute('data-tclose')); return; }
                var t = e.target.closest('[data-tab]');
                if (t) switchTab(+t.getAttribute('data-tab'));
            });
            tabs.addEventListener('auxclick', function (e) { var t = e.target.closest('[data-tab]'); if (t && e.button === 1) { e.preventDefault(); act(); closeTab(+t.getAttribute('data-tab')); } });
            tabs.addEventListener('dblclick', function (e) { if (!e.target.closest('[data-tab]') && S.loc) { act(); newTab(S.loc.id, S.path); } });
            tabs.addEventListener('contextmenu', function (e) {
                e.preventDefault();
                act();
                if (!S.loc) return;
                var t = e.target.closest('[data-tab]');
                tabMenu(e.clientX, e.clientY, t ? +t.getAttribute('data-tab') : S.tab);
            });

            // the quick filter box
            qfi.addEventListener('input', function () { act(); qfApply(qfi.value); });
            qfi.addEventListener('keydown', function (e) {
                act();
                if (e.key === 'Escape') { e.preventDefault(); qfClose(true); }
                else if (e.key === 'Backspace' && !qfi.value) { e.preventDefault(); qfClose(true); }
                else if (e.key === 'Tab') { e.preventDefault(); panel.focus({ preventScroll: true }); }
                else if (panelKey(e, true)) e.preventDefault();
                e.stopPropagation();
            });

            panel.addEventListener('keydown', function (e) {
                if (e.target !== panel || modalStack.length) return;
                if (panelKey(e, false)) e.preventDefault();
            });

            // drag and drop from the computer: upload
            var depth = 0;
            panel.addEventListener('dragenter', function (e) { if (!e.dataTransfer || Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') < 0) return; depth++; withPanel(pi, function () { if (S.loc && S.loc.access === 'rw') $('fbx-drop').classList.add('fbx-show'); }); });
            panel.addEventListener('dragleave', function () { if (--depth <= 0) { depth = 0; withPanel(pi, function () { $('fbx-drop').classList.remove('fbx-show'); }); } });
            panel.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) e.preventDefault(); });
            panel.addEventListener('drop', function (e) {
                depth = 0;
                if (!e.dataTransfer || !e.dataTransfer.files.length) return;
                e.preventDefault();
                act();
                $('fbx-drop').classList.remove('fbx-show');
                if (!S.loc || S.loc.access !== 'rw') return alertBox('Upload', 'You can only read "' + S.loc.label + '".');
                if (rootTop()) return alertBox('Upload', 'The top of the system (/) is protected. Open a folder first.');
                upload(e.dataTransfer.files);
            });
        });
    }
    function bind() {
        $('fbx-refresh').innerHTML = svg('refresh'); $('fbx-settings').innerHTML = svg('gear');
        $('fbx-find').innerHTML = svg('find', 15) + 'Find <span class="fbx-hint">Alt+F7</span>';
        $('fbx-find').onclick = function () { findDlg(); };
        $('fbx-wgetb').innerHTML = svg('globe', 15) + 'Download manager<span class="fbx-dlbadge" id="fbx-dlbadge" hidden></span>';
        dlBadge(null);
        dlBadgePoll();
        $('fbx-wgetb').onclick = function () { cmd('wget'); };
        $('fbx-wgetb').addEventListener('contextmenu', function (e) { e.preventDefault(); cmd('dllists'); });     // right-click: the download lists
        $('fbx-refresh').onclick = function () { refreshAll(); pollJobs(); };
        $('fbx-settings').onclick = function () { settingsDlg(); };
        $('fbx-hidden').onclick = function () { S.set.hidden = !S.set.hidden; saveSettings(); drawLocs(); renderAll(); $('fbx-hidden').setAttribute('aria-pressed', String(!!S.set.hidden)); };
        $('fbx-pmode').onclick = function (e) { var b = e.target.closest('[data-pm]'); if (b) setDual(b.getAttribute('data-pm') === 'dual'); };
        // a location or a favourite opens in the active panel, which then has the keys (as Double Commander's drive buttons)
        $('fbx-locs').onclick = function (e) { var b = e.target.closest('[data-id]'); if (b) { $('fbx-panel').focus({ preventScroll: true }); go(b.getAttribute('data-id'), ''); } };
        $('fbx-favs').onclick = function (e) { var b = e.target.closest('[data-fav]'); if (b) { var f = S.set.favs[+b.getAttribute('data-fav')]; $('fbx-panel').focus({ preventScroll: true }); if (f) go(f.loc, f.path); } };
        $('fbx-favs').addEventListener('contextmenu', function (e) { var b = e.target.closest('[data-fav]'); if (!b) return; e.preventDefault(); favMenu(e.clientX, e.clientY, +b.getAttribute('data-fav')); });
        $('fbx-keys').onclick = function (e) {
            var b = e.target.closest('[data-cmd]');
            if (!b || b.disabled) return;
            $('fbx-panel').focus({ preventScroll: true });
            var c = b.getAttribute('data-cmd');
            cmd(c === 'download' && e.shiftKey ? 'wget' : c);                 // Shift+click on Download: wget
        };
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
        bindMenu($('fbx-ctx'));
        bindMenu($('fbx-ctx2'));
        document.addEventListener('mousedown', function (e) {
            if (!e.target.closest('.fbx-ctx')) { $('fbx-ctx').hidden = true; $('fbx-ctx2').hidden = true; }
        }, true);
        window.addEventListener('blur', function () { menuClose(true); });
        window.addEventListener('resize', function () { menuClose(true); });
        bindPanel(0);
        bindPanel(1);
        var shiftOn = false;
        var shift = function (e) {
            if (!!e.shiftKey === shiftOn) return;
            shiftOn = !!e.shiftKey;
            $('fbx').classList.toggle('fbx-shift', shiftOn);
            $('fbx-modal').classList.toggle('fbx-shift', shiftOn);
        };
        // the mouse says whether Shift is held too: a Shift released over a menu, another window or the browser's
        // own context menu is never seen as released, and the Download button must not stay as if it were held.
        // Only a mouse that really moved (or clicked): the browser's own moves after a change on the page do not
        // carry the keys held.
        document.addEventListener('mousemove', function (e) { if (e.movementX || e.movementY) shift(e); }, true);
        ['mousedown', 'wheel'].forEach(function (t) { document.addEventListener(t, shift, true); });
        document.addEventListener('keydown', shift);
        document.addEventListener('keyup', shift);
        window.addEventListener('blur', function () { shift({ shiftKey: false }); });
        document.addEventListener('contextmenu', function () { setTimeout(function () { shift({ shiftKey: false }); }, 0); }, true);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && S.set && S.set.window === 'full' && !modalStack.length && document.activeElement && $('fbx').contains(document.activeElement)
                && !S.qf && document.activeElement.closest && !document.activeElement.closest('.fbx-panel')) setWindow('docked');
        });
        window.addEventListener('beforeunload', function (e) { if (S.uploads) { e.preventDefault(); e.returnValue = ''; } });
        var inFb = function (e) {
            LASTIN = !!(e.target && e.target.closest && e.target.closest('#fbx, #fbx-modal, .fbx-ctx'));
            if (LASTIN || modalStack.length) activity();
        };
        document.addEventListener('wheel', inFb, { capture: true, passive: true });
        document.addEventListener('mousedown', inFb, true);
        document.addEventListener('keydown', inFb, true);
        // leaving the page with a save still waiting (a column dragged a moment ago): send it on the way out
        window.addEventListener('pagehide', function () {
            if (!SAVE.set) return;
            clearTimeout(SAVE.t);
            var d = { action: 'settings', settings: SAVE.set };
            if (S.as) d.as = S.as;
            SAVE.set = null;
            try { fetch(BASE + 'api.php', { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', 'X-FileBrowser': '1' }, body: JSON.stringify(d) }); } catch (e) {}
        });
        // a double-click outside the floating window puts it back into the dashboard (unless a window is open)
        document.addEventListener('dblclick', function (e) {
            if (!S.set || S.set.window !== 'floating' || modalStack.length) return;
            if (e.target.closest && e.target.closest('#fbx, #fbx-modal, .fbx-ctx')) return;
            setWindow('docked');
        });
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
        if (u.rw) a.push(u.rw + ' read/write');
        if (u.ro) a.push(u.ro + ' read only');
        var shares = n ? n + ' share' + (n === 1 ? '' : 's') + ': ' + a.join(', ') : 'no shares';
        return u.fs ? shares + ' · elsewhere as Linux allows' : shares;
    }
    function drawUser() {
        var r = S.me, acting = r.user !== r.real;
        var rw = S.locs.filter(function (l) { return l.kind === 'share' && l.access === 'rw'; }).length;
        var ro = S.locs.filter(function (l) { return l.kind === 'share' && l.access !== 'rw'; }).length;
        $('fbx-user').classList.toggle('fbx-as', acting);
        $('fbx-who').innerHTML = acting ? 'working as <b>' + esc(r.user) + '</b>' : '<b>' + esc(r.user) + '</b>';
        $('fbx-badge').textContent = levelText({ admin: r.admin, rw: rw, ro: ro, fs: S.locs.filter(function (l) { return l.kind !== 'share'; }).length });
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
        return flushSettings().then(function () { return api('whoami'); }).then(function (r) {
            if (!r.ok) {
                if (S.as) { var bad = S.as; S.as = ''; alertBox('Work as', r.error || ('Cannot work as ' + bad)); return start(keepPlace); }
                showSignIn(r.error); return;
            }
            if (!r.user) { showSignIn(''); return; }
            S.me = r; S.set = normSet(r.settings); S.locs = r.locations;
            dlBadge(null);
            dlBadgePoll();
            if (r.maxPiece) S.chunk = Math.min(S.chunk, r.maxPiece);
            applyFont();
            applyTheme();
            if (r.missing && r.missing.length && !S.warned) {
                S.warned = true;
                alertBox('PHP on this NAS', 'This NAS\'s PHP does not have these functions, which the File Browser uses: ' + r.missing.join(', ') +
                    '.\nWhat needs them will not work. Please tell the developer.');
            }
            $('fbx').style.display = '';
            if (!S.bound) { bind(); S.bound = true; }
            drawUser();
            if (!keepPlace) { setWindow(S.set.window || 'docked', true); S.dual = !!S.set.dual; }
            $('fbx-hidden').setAttribute('aria-pressed', String(!!S.set.hidden));
            applyDual();
            if (!S.locs.length) {
                setActive(0);
                drawLocs();
                S.list = null; S.items = []; S.view = []; S.loc = null;
                $('fbx-grid').innerHTML = '<div class="fbx-empty" style="grid-column:1/-1">' + (S.as ? esc(S.as) + ' has' : 'You have') + ' no share on this NAS' +
                    (S.me.others === 'shares' ? ', and other users may only use their shares (Panel settings › Behaviour).' : ', and no volume Linux lets ' + (S.as ? 'them' : 'you') + ' into.') + '</div>';
                $('fbx-path').innerHTML = ''; $('fbx-tabs').innerHTML = ''; $('fbx-note').hidden = true; drawKeys();
                return;
            }
            // each panel's tabs: kept from before (working as someone else), or from the settings
            var saved = S.set.panels || [];
            [0, 1].forEach(function (i) {
                withPanel(i, function () {
                    var src = keepPlace ? S.tabs : ((saved[i] && saved[i].tabs) || []);
                    var at = keepPlace ? S.tab : ((saved[i] && saved[i].tab) || 0);
                    S.tabs = src.filter(function (t) { return locById(t.loc); }).map(function (t) { return { loc: t.loc, path: t.path || '', name: t.name || '', lock: t.lock || '' }; });
                    S.tab = Math.max(0, Math.min(at, S.tabs.length - 1));
                    S.loc = null; S.back = []; S.fwd = []; S.ticked = {}; S.filter = ''; S.qf = false;
                });
            });
            // where the left panel starts: a link (#place), "Start in" a location, or else its tabs (the last folder)
            var m = S.standalone && !keepPlace && location.hash.match(/^#([^:]*):(.*)$/), want = null;
            if (m) want = { loc: decodeURIComponent(m[1]), path: decodeURIComponent(m[2]) };
            else if (!keepPlace && S.set.start !== 'last') want = { loc: S.set.start, path: '' };
            else if (!keepPlace && !saved.length && S.set.last && S.set.last.loc) want = S.set.last;
            if (want && locById(want.loc)) {
                var t0 = S.tabs[S.tab];
                if (!t0) { S.tabs = [{ loc: want.loc, path: want.path || '', name: '', lock: '' }]; S.tab = 0; }
                else if (!t0.lock) { t0.loc = want.loc; t0.path = want.path || ''; }
            }
            setActive(keepPlace ? S.act : 0);
            var loads = [loadPanel(0)];
            if (S.dual) loads.push(loadPanel(1));
            Promise.all(loads).then(function () { drawLocs(); drawKeys(); $('fbx-panel').focus({ preventScroll: true }); });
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
