<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use Psr\Log\LoggerInterface;

/**
 * Étiquettes collaboratives des fichiers, dont celles posées par Recognize (reconnaissance d'objets, de lieux,
 * de visages…). Recognize marque aussi chaque fichier analysé d'une étiquette invisible « Tagged by recognize ».
 */
class TagService {
	private const RECOGNIZE_MARKER = 'Tagged by recognize';

	public function __construct(
		private ISystemTagManager $tagManager,
		private ISystemTagObjectMapper $objectMapper,
		private IAppManager $appManager,
		private IAppConfig $appConfig,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	public function recognizeInstalled(): bool {
		return (bool)$this->settings->get('recognize_integration') && $this->appManager->isInstalled('recognize');
	}

	/**
	 * Recognize analyse-t-il les images (reconnaissance d'objets activée par l'administrateur) ?
	 */
	public function recognizeTagging(): bool {
		if (!$this->recognizeInstalled()) {
			return false;
		}
		foreach (['imagenet.enabled', 'landmarks.enabled', 'faces.enabled'] as $key) {
			if ($this->appConfig->getValueString('recognize', $key, 'false', lazy: true) === 'true') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Étiquettes visibles de chaque fichier et indicateur « analysé par Recognize ».
	 *
	 * @param int[] $fileIds
	 * @return array<int, array{tags: string[], analysed: bool}>
	 */
	public function forFiles(array $fileIds): array {
		$fileIds = array_values(array_unique(array_filter(array_map('intval', $fileIds))));
		if ($fileIds === []) {
			return [];
		}
		try {
			$byFile = $this->objectMapper->getTagIdsForObjects(array_map('strval', $fileIds), 'files');
			$allIds = array_values(array_unique(array_merge(...array_values($byFile ?: [[]]))));
			$tags = $allIds !== [] ? $this->tagManager->getTagsByIds($allIds) : [];
		} catch (\Throwable $e) {
			$this->logger->warning('Lecture des étiquettes impossible : ' . $e->getMessage());
			return [];
		}
		$out = [];
		foreach ($byFile as $fileId => $tagIds) {
			$names = [];
			$analysed = false;
			foreach ($tagIds as $tid) {
				$tag = $tags[$tid] ?? null;
				if ($tag === null) {
					continue;
				}
				if (str_starts_with($tag->getName(), self::RECOGNIZE_MARKER)) {
					$analysed = true;
				} elseif ($tag->isUserVisible()) {
					$names[] = $tag->getName();
				}
			}
			sort($names, SORT_NATURAL | SORT_FLAG_CASE);
			$out[(int)$fileId] = ['tags' => $names, 'analysed' => $analysed];
		}
		return $out;
	}
}
