<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Exception\ValidationException;
use OCA\GestionProjets\Service\ExchangeService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Import d'un planning (MS Project XML, Excel, CSV) et export du planning (MS Project XML, Excel).
 */
class ExchangeController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private ExchangeService $exchange,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function import(int $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$file = $this->request->getUploadedFile('file');
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
				throw new ValidationException('Aucun fichier reçu');
			}
			return $this->exchange->importFile($id, $this->uid(), (string)$file['name'], (string)file_get_contents((string)$file['tmp_name']));
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(int $id, string $format = 'xlsx'): Response {
		try {
			$file = $format === 'msproject'
				? $this->exchange->exportMsProject($id, $this->uid())
				: $this->exchange->exportXlsx($id, $this->uid());
		} catch (\Throwable $e) {
			return $this->handle(static function () use ($e) {
				throw $e;
			});
		}
		return new DataDownloadResponse($file['content'], $file['filename'], $file['mime']);
	}
}
