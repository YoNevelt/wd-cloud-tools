<?php
// Lists the PHP functions the app calls (not its own), for fb_needed_functions() in lib.php:
//   php test/functions.php src/filebrowser/web
$user = array();
$calls = array();
foreach (glob($argv[1] . '/*.php') as $f) {
    $t = token_get_all(file_get_contents($f));
    $n = count($t);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($t[$i]) || $t[$i][0] !== T_STRING) continue;
        $p = $i; do { $p--; } while ($p >= 0 && is_array($t[$p]) && $t[$p][0] === T_WHITESPACE);
        $q = $i; do { $q++; } while ($q < $n && is_array($t[$q]) && $t[$q][0] === T_WHITESPACE);
        if ($q >= $n || $t[$q] !== '(') continue;
        if ($p >= 0 && is_array($t[$p]) && $t[$p][0] === T_FUNCTION) $user[strtolower($t[$i][1])] = 1;
        elseif ($p >= 0 && is_array($t[$p]) && in_array($t[$p][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true)) continue;
        else $calls[strtolower($t[$i][1])] = 1;
    }
}
$out = array_values(array_diff(array_keys($calls), array_keys($user)));
sort($out);
echo implode(' ', $out), "\n";
