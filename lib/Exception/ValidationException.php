<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Exception;

class ValidationException extends \Exception {
	public function __construct(string $message = '', int $code = 400, ?\Throwable $previous = null) {
		parent::__construct($message, $code, $previous);
	}
}
