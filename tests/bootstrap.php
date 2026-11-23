<?php

declare(strict_types=1);

// Les tests unitaires ne nécessitent pas d'instance Nextcloud : l'autoload Composer
// fournit les classes de l'application, et les interfaces OCP (nextcloud/ocp) sont chargées ci-dessous.
require_once __DIR__ . '/../vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
	foreach (['OCP\\' => 'OCP/', 'NCU\\' => 'NCU/'] as $prefix => $dir) {
		if (str_starts_with($class, $prefix)) {
			$file = __DIR__ . '/../vendor/nextcloud/ocp/' . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file)) {
				require_once $file;
			}
		}
	}
});
