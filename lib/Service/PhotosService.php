<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\Node;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Album collaboratif Photos du projet, tenu à jour côté serveur (application Photos facultative) :
 * les images et vidéos déposées dans le dossier du projet y sont ajoutées, et les collaborateurs suivent
 * l'équipe du projet. L'album appartient au propriétaire du dossier : Photos n'accepte que ses fichiers.
 */
class PhotosService {
	private const MAPPER = 'OCA\\Photos\\Album\\AlbumMapper';

	public function __construct(
		private SettingsService $settings,
		private MemberMapper $memberMapper,
		private LoggerInterface $logger,
		private IDBConnection $db,
	) {
	}

	public static function isMedia(string $mimetype): bool {
		return str_starts_with($mimetype, 'image/') || str_starts_with($mimetype, 'video/');
	}

	private function mapper(): ?object {
		if (!$this->settings->get('photos_integration') || !$this->settings->get('photos_auto_album') || !class_exists(self::MAPPER)) {
			return null;
		}
		try {
			return \OCP\Server::get(self::MAPPER);
		} catch (\Throwable) {
			return null;
		}
	}

	private function albumId(object $mapper, Project $project): ?int {
		if (!$project->getPhotosAlbum() || !$project->getPhotosOwner()) {
			return null;
		}
		$album = $mapper->getByName((string)$project->getPhotosAlbum(), (string)$project->getPhotosOwner());
		return $album !== null ? (int)$album->getId() : null;
	}

	/**
	 * Le fichier est-il déjà dans l'album ? Lu directement dans la table de Photos : AlbumMapper::getForAlbumIdAndFileId
	 * ne renvoie null pour un fichier absent qu'à partir de Photos 4 (Nextcloud 31).
	 */
	private function inAlbum(int $albumId, int $fileId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id')->from('photos_albums_files')
			->where($qb->expr()->eq('album_id', $qb->createNamedParameter($albumId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetch() !== false;
		$result->closeCursor();
		return $found;
	}

	public function addToAlbum(Project $project, Node $node, string $owner): bool {
		if (!self::isMedia((string)$node->getMimetype()) || $owner !== $project->getPhotosOwner()) {
			return false;
		}
		$mapper = $this->mapper();
		if ($mapper === null) {
			return false;
		}
		try {
			$albumId = $this->albumId($mapper, $project);
			if ($albumId === null || $this->inAlbum($albumId, (int)$node->getId())) {
				return false;
			}
			$mapper->addFile($albumId, (int)$node->getId(), $owner);
			return true;
		} catch (\Throwable $e) {
			$this->logger->info('Ajout à l\'album Photos impossible : ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Collaborateurs de l'album = membres et groupes du projet (hors propriétaire de l'album) ;
	 * un lien public éventuellement créé dans Photos est conservé.
	 */
	public function syncCollaborators(Project $project): void {
		$mapper = $this->mapper();
		if ($mapper === null) {
			return;
		}
		try {
			$albumId = $this->albumId($mapper, $project);
			if ($albumId === null) {
				return;
			}
			$wanted = [];
			foreach ($this->memberMapper->findByProject((int)$project->getId()) as $m) {
				if ($m->getType() === 'user' && $m->getPrincipal() === $project->getPhotosOwner()) {
					continue;
				}
				$wanted[] = ['id' => (string)$m->getPrincipal(), 'type' => $m->getType() === 'group' ? 1 : 0];
			}
			foreach ($mapper->getCollaborators($albumId) as $c) {
				if ((int)$c['type'] === 3) {
					$wanted[] = ['id' => (string)$c['id'], 'type' => 3];
				}
			}
			$mapper->setCollaborators($albumId, $wanted);
		} catch (\Throwable $e) {
			$this->logger->info('Mise à jour des collaborateurs de l\'album impossible : ' . $e->getMessage());
		}
	}
}
