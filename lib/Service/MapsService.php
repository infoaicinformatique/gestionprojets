<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\Project;
use OCA\GestionProjets\Exception\ValidationException;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Intégration Maps : carte du projet.
 *
 * Pour Maps, une « carte personnelle » est un dossier contenant un fichier `.index.maps` ; ses lieux sont dans
 * `.favorites.json` (GeoJSON). La carte est créée dans le dossier du projet, déjà partagé avec l'équipe : chacun la
 * retrouve dans « Mes cartes » de Maps et peut y ajouter des lieux selon ses droits sur le dossier.
 */
class MapsService {
	public const FOLDER_NAME = 'Carte du projet';

	public function __construct(
		private FolderService $folders,
		private IAppManager $appManager,
		private IURLGenerator $urlGenerator,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('maps_integration') && $this->appManager->isInstalled('maps');
	}

	/**
	 * Crée (ou retrouve) la carte dans le dossier du projet et renvoie l'identifiant de son dossier.
	 */
	public function createMap(Project $project): int {
		if (!$this->isAvailable()) {
			throw new ValidationException('L\'intégration Maps n\'est pas disponible');
		}
		$root = $this->folders->getAttachmentFolder($project, null);
		try {
			$folder = $root->get(self::FOLDER_NAME);
			if (!$folder instanceof Folder) {
				throw new ValidationException('« ' . self::FOLDER_NAME . ' » existe déjà et n\'est pas un dossier');
			}
		} catch (NotFoundException) {
			$folder = $root->newFolder(self::FOLDER_NAME);
		}
		if (!$folder->nodeExists('.index.maps')) {
			$folder->newFile('.index.maps', '{}');
		}
		if (!$folder->nodeExists('.favorites.json')) {
			$folder->newFile('.favorites.json', (string)json_encode(['type' => 'FeatureCollection', 'features' => []], JSON_PRETTY_PRINT));
		}
		return $folder->getId();
	}

	public function mapUrl(int $folderId): string {
		return $this->urlGenerator->getAbsoluteURL('/index.php/apps/maps/m/' . $folderId);
	}

	public function placeUrl(float $lat, float $lng): string {
		return $this->urlGenerator->getAbsoluteURL('/index.php/apps/maps/openGeoLink/' . rawurlencode('geo:' . $lat . ',' . $lng));
	}

	/**
	 * Lieux de la carte du projet (lus dans `.favorites.json`), ou null s'il n'y a pas de carte.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	public function getPlaces(Project $project): ?array {
		if (!$project->getMapFolderId() || !$this->isAvailable()) {
			return null;
		}
		$folder = $this->folders->getNodeForUser((string)$project->getFolderOwner(), (int)$project->getMapFolderId());
		if (!$folder instanceof Folder) {
			return null;
		}
		try {
			$file = $folder->get('.favorites.json');
			$data = $file instanceof File ? json_decode((string)$file->getContent(), true) : null;
		} catch (NotFoundException) {
			return [];
		} catch (\Throwable $e) {
			$this->logger->warning('Lecture de la carte du projet impossible : ' . $e->getMessage());
			return [];
		}
		$places = [];
		foreach (($data['features'] ?? []) as $i => $feature) {
			$coords = $feature['geometry']['coordinates'] ?? null;
			if (!is_array($coords) || count($coords) < 2) {
				continue;
			}
			$props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
			$lat = (float)$coords[1];
			$lng = (float)$coords[0];
			$places[] = [
				'id' => (int)$i,
				'name' => (string)($props['Title'] ?? $props['name'] ?? ''),
				'category' => (string)($props['Category'] ?? ''),
				'comment' => (string)($props['Comment'] ?? ''),
				'lat' => $lat,
				'lng' => $lng,
				'url' => $this->placeUrl($lat, $lng),
			];
		}
		return $places;
	}
}
