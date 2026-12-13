<?php
// Run only on an isolated WordPress installation. No changes are saved.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Local WP-CLI only');
}
require_once dirname(CSGS_TRECHOS_ENTRY) . '/inc/class-csgs-trechos-admin.php';
$check = static function ($pass, $label) {
    if (!$pass) WP_CLI::error($label);
    WP_CLI::success($label);
};
$base = ['titulo'=>'Sample','codigo'=>'<!-- sample -->','local'=>'head'];
$parse = static fn($rules) => CSGS_Trechos_Admin::item_de($rules + $base)[0];
foreach ([100,101] as $n) {
    $paths = array_map(fn($i)=>"/p$i/", range(1,$n));
    $item = $parse(['onde'=>'exceto','enderecos'=>$paths]);
    $check($n === 100 ? count($item['enderecos']) === $n : $item === null, "$n paths");
}
foreach ([30,31] as $n) {
    $types = array_map(fn($i)=>"cpt:type$i", range(1,$n));
    $item = $parse(['paginas'=>$types]);
    $check($n === 30 ? count($item['paginas']) === $n : $item === null, "$n types");
}
$check(!$parse(['paginas'=>['unknown']]), 'Unknown page rule rejected');
$except = static fn($url) => $parse(['onde'=>'exceto','enderecos'=>[$url]]);
$a = $except('/checkout/?utm_source=test');
$b = $except('/other/');
$check($a && $a['enderecos'] === $except(home_url('/checkout/'))['enderecos'], 'Relative query normalized');
$import = new ReflectionMethod(CSGS_Trechos_Admin::class, 'acrescentar');
[$items,$result] = $import->invoke(null, [], [$a,$b,$a], 'JSON');
$check(count($items) === 2 && $result['repetidos'] === 1, 'Different targeting preserved');
$a['lixeira'] = time();
[, $result] = $import->invoke(null, ['trashed'=>$a], [$a], 'JSON');
$check($result['importados'] === 1, 'Trash does not block import');
