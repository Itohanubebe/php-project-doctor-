<?php

declare(strict_types=1);

require __DIR__ . '/../src/Doctor.php';

use PhpProjectDoctor\Doctor;

$root = sys_get_temp_dir() . '/phpdoctor-' . bin2hex(random_bytes(4));
mkdir($root);
file_put_contents($root . '/composer.json', '{}');
mkdir($root . '/vendor');
file_put_contents($root . '/vendor/autoload.php', '<?php');
$checks = (new Doctor())->inspect($root);
$names = array_column($checks, 'check');
if (!in_array('PHP version', $names, true) || !in_array('Composer manifest', $names, true)) {
    fwrite(STDERR, "Expected checks were not returned.\n");
    exit(1);
}
unlink($root . '/vendor/autoload.php');
rmdir($root . '/vendor');
unlink($root . '/composer.json');
rmdir($root);
echo "All PHP Project Doctor smoke tests passed.\n";
