<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Controller;

use OCA\GestionProjets\Service\SharedFolderService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Dossiers d'équipe de la barre latérale (communs à tous les utilisateurs).
 */
class SharedFolderController extends BaseController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		LoggerInterface $logger,
		private SharedFolderService $folders,
	) {
		parent::__construct($request, $userSession, $logger);
	}

	#[NoAdminRequired]
	public function index(): JSONResponse {
		return $this->handle(fn () => $this->folders->list($this->uid()));
	}

	#[NoAdminRequired]
	public function create(string $name = ''): JSONResponse {
		return $this->handle(fn () => $this->folders->create($this->uid(), $name));
	}

	#[NoAdminRequired]
	public function rename(string $folderId, string $name = ''): JSONResponse {
		return $this->handle(fn () => $this->folders->rename($this->uid(), $folderId, $name));
	}

	#[NoAdminRequired]
	public function destroy(string $folderId): JSONResponse {
		return $this->handle(fn () => $this->folders->delete($this->uid(), $folderId));
	}

	/** Range le projet dans le dossier ({folderId} vide ou « none » : hors dossier d'équipe). */
	#[NoAdminRequired]
	public function place(int $projectId, string $folderId = ''): JSONResponse {
		return $this->handle(fn () => $this->folders->place($this->uid(), $projectId, $folderId !== '' && $folderId !== 'none' ? $folderId : null));
	}

	#[NoAdminRequired]
	public function move(int $projectId, int $dir = 1): JSONResponse {
		return $this->handle(fn () => $this->folders->move($this->uid(), $projectId, $dir));
	}
}
