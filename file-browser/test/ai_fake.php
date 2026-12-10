<?php
// A stand-in for Hugging Face and Ollama in the tests (php -S ... ai_fake.php): the parts of their sites the
// File Browser asks. Anything else is served from the folder as it is.
$u = parse_url($_SERVER['REQUEST_URI']);
$p = rawurldecode($u['path']);
parse_str(isset($u['query']) ? $u['query'] : '', $q);

function fake_bytes($seed, $n)
{
    $out = '';
    $h = $seed;
    while (strlen($out) < $n) { $h = md5($h, true); $out .= $h; }
    return substr($out, 0, $n);
}
function fake_hf_file($path)
{
    return $path === 'README.md' ? "# tiny\n" : fake_bytes('hf:' . $path, $path === 'tiny-Q4.gguf' ? 300000 : 2000);
}
function fake_blobs($model)
{
    $b = array('config' => '{"model_format":"gguf"}', 'model' => fake_bytes('ollama:' . $model, 250000), 'params' => '{"stop":["<|end|>"]}');
    return $b;
}
function fake_json($v) { header('Content-Type: application/json'); echo json_encode($v); exit; }
function fake_404() { http_response_code(404); echo 'not found'; exit; }

$sha = str_repeat('ab', 20);
if (strpos($p, '/hf/') === 0) {
    $r = substr($p, 3);
    if ($r === '/api/models') {
        $list = array(array('id' => 'acme/tiny-gguf', 'downloads' => 123456, 'likes' => 7, 'pipeline_tag' => 'text-generation'),
            array('id' => 'acme/gated', 'downloads' => 99, 'likes' => 1), array('id' => '../evil', 'downloads' => 1));
        if (!empty($q['search'])) $list[] = array('id' => 'acme/' . $q['search'] . '-small', 'downloads' => 5);
        if (isset($q['filter']) && $q['filter'] === 'gguf') $list[] = array('id' => 'acme/only-with-filter', 'downloads' => 1);
        fake_json($list);
    }
    if (preg_match('#^/api/models/(acme/[a-z-]+)$#', $r, $m)) {
        if ($m[1] === 'acme/gated' && (isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '') !== 'Bearer hf_testtoken123') { http_response_code(401); exit; }
        $files = array('README.md', 'tiny-Q4.gguf', 'tiny-Q8.gguf', 'sub/config.json');
        $sib = array();
        foreach ($files as $f) $sib[] = array('rfilename' => $f, 'size' => strlen(fake_hf_file($f)));
        $sib[] = array('rfilename' => '../evil', 'size' => 1);
        fake_json(array('id' => $m[1], 'sha' => $sha, 'gated' => $m[1] === 'acme/gated' ? 'manual' : false, 'siblings' => $sib));
    }
    // buckets: acme/mirror (public, its tree in two pages), acme/secret (private: hf_testtoken123)
    $bkAuth = (isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '') === 'Bearer hf_testtoken123';
    $bkFiles = array('models/README.md' => 7, 'models/sub/tiny-Q4.gguf' => 300000, 'notes.txt' => 2000);
    $bkInfo = function ($id) use ($bkFiles) { return array('id' => $id, 'private' => $id === 'acme/secret', 'size' => array_sum($bkFiles), 'totalFiles' => count($bkFiles), 'repoType' => 'bucket'); };
    if (preg_match('#^/api/buckets/acme/(mirror|secret)$#', $r, $m)) {
        if ($m[1] === 'secret' && !$bkAuth) { http_response_code(401); exit; }
        fake_json($bkInfo('acme/' . $m[1]));
    }
    if ($r === '/api/buckets/acme') {
        $l = array($bkInfo('acme/mirror'));
        if ($bkAuth) $l[] = $bkInfo('acme/secret');
        if (!empty($q['search'])) $l = array_values(array_filter($l, function ($b) use ($q) { return strpos($b['id'], $q['search']) !== false; }));
        fake_json($l);
    }
    if (preg_match('#^/api/buckets/acme/(mirror|secret)/tree(?:/(.+))?$#', $r, $m)) {
        if ($m[1] === 'secret' && !$bkAuth) { http_response_code(401); exit; }
        $pre = isset($m[2]) ? $m[2] . '/' : '';
        $all = array();
        foreach ($bkFiles as $f => $n) if ($pre === '' || strpos($f, $pre) === 0) $all[] = array('type' => 'file', 'path' => $f, 'size' => $n, 'xetHash' => md5($f));
        if ($pre === '') {
            $all[] = array('type' => 'file', 'path' => 'models/link', 'size' => 5, 'mode' => 0120777);      // a link: left out
            $all[] = array('type' => 'file', 'path' => '../evil', 'size' => 1);
        }
        $page = isset($q['cursor']) ? 1 : 0;
        $chunks = array_chunk($all, 2);
        if ($page === 0 && count($chunks) > 1) {
            $next = 'http://' . $_SERVER['HTTP_HOST'] . '/hf/api/buckets/acme/' . $m[1] . '/tree' . (isset($m[2]) ? '/' . rawurlencode($m[2]) : '') . '?limit=2&recursive=true&cursor=Mg%3D%3D';
            header('Link: <' . $next . '>; rel="next"');
        }
        fake_json($page === 0 ? $chunks[0] : array_merge(array(), ...array_slice($chunks, 1)));
    }
    if (preg_match('#^/buckets/acme/(mirror|secret)/resolve/(.+)$#', $r, $m)) {
        if ($m[1] === 'secret' && !$bkAuth) { http_response_code(401); exit; }
        if (!isset($bkFiles[$m[2]])) fake_404();
        header('Location: http://' . $_SERVER['HTTP_HOST'] . '/hf/cdn/' . rawurlencode($m[2]), true, 302);     // to the CDN, as Hugging Face does
        exit;
    }
    if (preg_match('#^/cdn/(.+)$#', $r, $m) && isset($bkFiles[$m[1]])) {
        $t = fake_bytes('bucket:' . $m[1], $bkFiles[$m[1]]);
        header('Content-Length: ' . strlen($t));
        echo $t;
        exit;
    }
    if (preg_match('#^/(acme/[a-z-]+)/resolve/([0-9a-z]+)/(.+)$#', $r, $m)) {
        if ($m[1] === 'acme/gated' && (isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '') !== 'Bearer hf_testtoken123') { http_response_code(401); exit; }
        if ($m[2] !== $sha && $m[2] !== 'main') fake_404();
        $t = fake_hf_file($m[3]);
        header('Content-Length: ' . strlen($t));
        echo $t;
        exit;
    }
    fake_404();
}
if (strpos($p, '/ollama/') === 0) {
    $r = substr($p, 7);
    if ($r === '/search') {
        header('Content-Type: text/html');
        echo '<html><body><a href="/library">Models</a><ul>';
        foreach (array('tinyllm' => 'A tiny model for tests.', 'badllm' => 'Its parts do not match.') as $n => $d) {
            echo '<li><a href="/library/' . $n . '" class="group"><div><h2><span x-test-search-response-title>' . $n . '</span></h2>' .
                '<p class="max-w-lg">' . $d . ' &amp; more</p><span x-test-capability>tools</span><span x-test-size>1b</span><span x-test-size>7b</span>' .
                '<span x-test-pull-count>1.2M</span></div></a></li>';
        }
        echo '<li><a href="/someone/custom-model"><h2>someone/custom-model</h2><p>Made by someone.</p></a></li></ul></body></html>';
        exit;
    }
    if (preg_match('#^/library/([a-z]+)/tags$#', $r, $m)) {
        echo '<html><a href="/library/' . $m[1] . ':latest">latest</a><span> 4.7GB </span><a href="/library/' . $m[1] . ':latest">again</a>' .
            '<a href="/library/' . $m[1] . ':1b">1b</a><p>1.3GB</p><a href="/library/other:9b">x</a></html>';
        exit;
    }
    fake_404();
}
if (strpos($p, '/reg/') === 0) {
    $r = substr($p, 4);
    if (preg_match('#^/v2/library/([a-z]+)/manifests/([a-z0-9]+)$#', $r, $m)) {
        if (strpos(isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '', 'manifest.v2') === false) fake_404();
        $b = fake_blobs($m[1]);
        $d = function ($t) { return array('mediaType' => 'x', 'digest' => 'sha256:' . hash('sha256', $t), 'size' => strlen($t)); };
        $layers = array($d($b['model']), $d($b['params']));
        fake_json(array('schemaVersion' => 2, 'config' => $d($b['config']), 'layers' => $layers));
    }
    if (preg_match('#^/v2/library/([a-z]+)/blobs/sha256:([0-9a-f]{64})$#', $r, $m)) {
        foreach (fake_blobs($m[1]) as $t) {
            if (hash('sha256', $t) !== $m[2]) continue;
            if ($m[1] === 'badllm' && strlen($t) > 1000) $t[100] = $t[100] === 'x' ? 'y' : 'x';     // damaged on the way
            header('Content-Length: ' . strlen($t));
            echo $t;
            exit;
        }
        fake_404();
    }
    fake_404();
}
return false;
