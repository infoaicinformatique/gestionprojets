<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Exception\NotFoundException;
use OCA\GestionProjets\Service\AttachmentService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class AttachmentController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private AttachmentService $attachments,
		private \OCA\GestionProjets\Service\DocumentService $documents,
		private \OCA\GestionProjets\Service\WhiteboardService $whiteboards,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(int $id, ?int $taskId = null): JSONResponse {
		return $this->handle(fn () => $this->attachments->list($id, $taskId, $this->uid()));
	}

	#[NoAdminRequired]
	public function upload(int $id, ?int $taskId = null): JSONResponse {
		return $this->handle(function () use ($id, $taskId) {
			$file = $this->request->getUploadedFile('file');
			if (!is_array($file)) {
				throw new \InvalidArgumentException('Aucun fichier reçu');
			}
			// Prise en charge de l'envoi multiple (file[])
			if (is_array($file['name'] ?? null)) {
				$result = [];
				foreach ($file['name'] as $i => $name) {
					$result[] = $this->attachments->upload($id, $taskId, $this->uid(), [
						'name' => $name,
						'tmp_name' => $file['tmp_name'][$i],
						'error' => $file['error'][$i],
						'size' => $file['size'][$i],
					]);
				}
				return $result;
			}
			return [$this->attachments->upload($id, $taskId, $this->uid(), $file)];
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function link(int $id, ?int $taskId = null, ?int $fileId = null, ?string $path = null): JSONResponse {
		return $this->handle(fn () => $this->attachments->link($id, $taskId, $this->uid(), $fileId, $path), Http::STATUS_CREATED);
	}

	/**
	 * Nouveau document Markdown (édité avec Text) dans le dossier du projet.
	 */
	#[NoAdminRequired]
	public function document(int $id, string $title, string $template = 'blank', ?int $taskId = null): JSONResponse {
		return $this->handle(fn () => $this->documents->create($id, $taskId, $this->uid(), $title, $template), Http::STATUS_CREATED);
	}

	/**
	 * Nouveau tableau blanc (Whiteboard) dans le dossier du projet, à partir d'un modèle.
	 */
	#[NoAdminRequired]
	public function whiteboard(int $id, string $title, string $template = 'blank', ?int $taskId = null): JSONResponse {
		return $this->handle(fn () => $this->whiteboards->create($id, $taskId, $this->uid(), $title, $template), Http::STATUS_CREATED);
	}

	/**
	 * Projets et tâches auxquels un fichier est joint (onglet « Projets » de Files).
	 */
	#[NoAdminRequired]
	public function byFile(int $fileId): JSONResponse {
		return $this->handle(fn () => $this->attachments->listByFile($fileId, $this->uid()));
	}

	/**
	 * Projet d'un dossier de Fichiers (bandeau en tête de liste), ou null.
	 */
	#[NoAdminRequired]
	public function folderProject(int $fileId): JSONResponse {
		return $this->handle(fn () => ['project' => $this->attachments->projectOfFolder($fileId, $this->uid())]);
	}

	#[NoAdminRequired]
	public function destroy(int $id, bool $deleteFile = false): JSONResponse {
		return $this->handle(function () use ($id, $deleteFile) {
			$this->attachments->delete($id, $this->uid(), $deleteFile);
			return ['status' => 'ok'];
		});
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function download(int $id): Response {
		try {
			$file = $this->attachments->getFileForDownload($id, $this->uid());
			$stream = $file->fopen('rb');
			if ($stream === false) {
				throw new NotFoundException('Fichier illisible');
			}
			$response = new StreamResponse($stream);
			$name = $file->getName();
			$response->addHeader('Content-Type', $file->getMimetype() ?: 'application/octet-stream');
			$response->addHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
			$response->addHeader('Content-Length', (string)$file->getSize());
			return $response;
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (\Throwable $e) {
			$this->logger->error($e->getMessage(), ['exception' => $e]);
			return new JSONResponse(['message' => 'Téléchargement impossible'], Http::STATUS_NOT_FOUND);
		}
	}
}
