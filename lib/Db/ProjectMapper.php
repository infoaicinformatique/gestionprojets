<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends BaseMapper<Project>
 */
class ProjectMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gp_projects', Project::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function find(int $id): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @return Project[]
	 */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('name', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @param int[] $ids
	 * @return Project[]
	 */
	/**
	 * @return Project[]
	 */
	public function findTemplates(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('is_template', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->orderBy('name');
		return $this->findEntities($qb);
	}

	public function findByIds(array $ids): array {
		if ($ids === []) {
			return [];
		}
		$result = [];
		foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('name', 'ASC');
			$result = array_merge($result, $this->findEntities($qb));
		}
		return $result;
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	/**
	 * Projet relié à une conversation Talk.
	 */
	public function findByTalkToken(string $token): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('talk_token', $qb->createNamedParameter($token)));
		return $this->findEntity($qb);
	}

	public function findByMattermostChannel(string $channelId): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('mattermost_channel_id', $qb->createNamedParameter($channelId)));
		return $this->findEntity($qb);
	}

	public function findByRocketchatRoom(string $roomId): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('rocketchat_room_id', $qb->createNamedParameter($roomId)));
		return $this->findEntity($qb);
	}

	public function findByWidgetToken(string $token): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('widget_token', $qb->createNamedParameter($token)));
		return $this->findEntity($qb);
	}

	/**
	 * Projets liés à un formulaire (application Formulaires).
	 *
	 * @return Project[]
	 */
	public function findByFormId(int $formId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)));
		return $this->findEntities($qb);
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function findByCalendarToken(string $token): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('calendar_token', $qb->createNamedParameter($token)));
		return $this->findEntity($qb);
	}

	/**
	 * Projet synchronisé avec un tableau Deck.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function findByDeckBoard(int $boardId): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('deck_board_id', $qb->createNamedParameter($boardId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		return $this->findEntity($qb);
	}

	/**
	 * Projets dont le dossier est l'un des dossiers donnés.
	 *
	 * @param int[] $folderIds
	 * @return Project[]
	 */
	public function findByFolderIds(array $folderIds): array {
		if ($folderIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->in('folder_id', $qb->createNamedParameter(array_values(array_map('intval', $folderIds)), IQueryBuilder::PARAM_INT_ARRAY)));
		return $this->findEntities($qb);
	}

	/**
	 * Projet dont la table de suivi (Tables) est la table donnée.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function findByTableId(int $tableId): Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('table_id', $qb->createNamedParameter($tableId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		return $this->findEntity($qb);
	}
}
