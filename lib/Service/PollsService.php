<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Service;

use OCA\GestionProjets\Db\MemberMapper;
use OCA\GestionProjets\Db\Project;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Intégration Polls : sondages du projet.
 *
 * Un sondage appartient au projet quand sa description contient le lien du projet (ajouté automatiquement
 * lorsqu'il est créé depuis Gestion de projets, ou collé à la main dans Polls) et que son auteur fait partie
 * de l'équipe. Les résultats sont lus dans les tables de Polls (lecture seule).
 */
class PollsService {
	public function __construct(
		private IDBConnection $db,
		private IAppManager $appManager,
		private IURLGenerator $urlGenerator,
		private SettingsService $settings,
		private MemberMapper $memberMapper,
		private PrincipalService $principals,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return (bool)$this->settings->get('polls_integration') && $this->appManager->isInstalled('polls');
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listForProject(Project $project): array {
		if (!$this->isAvailable()) {
			return [];
		}
		try {
			return $this->read($project);
		} catch (\Throwable $e) {
			$this->logger->warning('Lecture des sondages impossible : ' . $e->getMessage(), ['exception' => $e]);
			return [];
		}
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function read(Project $project): array {
		$id = (int)$project->getId();
		$marker = '/apps/gestionprojets/projects/' . $id;
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'type', 'title', 'description', 'owner', 'created', 'expire')
			->from('polls_polls')
			->where($qb->expr()->like('description', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($marker) . '%')))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('created', 'DESC');
		$team = array_flip($this->principals->expandMembers($this->memberMapper->findByProject($id)));
		$polls = [];
		$result = $qb->executeQuery();
		while ($row = $result->fetch()) {
			// /projects/1 ne doit pas correspondre à /projects/12
			if (!preg_match('#' . preg_quote($marker, '#') . '(?![0-9])#', (string)$row['description']) || !isset($team[(string)$row['owner']])) {
				continue;
			}
			$polls[(int)$row['id']] = $row;
		}
		$result->closeCursor();
		if ($polls === []) {
			return [];
		}

		$options = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'poll_id', 'poll_option_text', 'timestamp', 'duration', 'confirmed')
			->from('polls_options')
			->where($qb->expr()->in('poll_id', $qb->createNamedParameter(array_keys($polls), IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('order');
		$result = $qb->executeQuery();
		while ($o = $result->fetch()) {
			$options[(int)$o['poll_id']][(int)$o['id']] = [
				'id' => (int)$o['id'],
				'text' => (string)$o['poll_option_text'],
				'timestamp' => (int)$o['timestamp'] ?: null,
				'duration' => (int)$o['duration'],
				'confirmed' => (int)$o['confirmed'] > 0,
				'yes' => 0,
				'maybe' => 0,
				'no' => 0,
			];
		}
		$result->closeCursor();

		$participants = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('poll_id', 'user_id', 'vote_option_id', 'vote_answer')
			->from('polls_votes')
			->where($qb->expr()->in('poll_id', $qb->createNamedParameter(array_keys($polls), IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		while ($v = $result->fetch()) {
			$pid = (int)$v['poll_id'];
			$oid = (int)$v['vote_option_id'];
			$answer = (string)$v['vote_answer'];
			if (isset($options[$pid][$oid]) && in_array($answer, ['yes', 'maybe', 'no'], true)) {
				$options[$pid][$oid][$answer]++;
				$participants[$pid][(string)$v['user_id']] = true;
			}
		}
		$result->closeCursor();

		$now = $this->time->getTime();
		$list = [];
		foreach ($polls as $pid => $p) {
			$opts = array_values($options[$pid] ?? []);
			$leader = null;
			foreach ($opts as $o) {
				$score = $o['yes'] * 2 + $o['maybe'];
				if ($o['confirmed'] || ($score > 0 && ($leader === null || (!$leader['confirmed'] && $score > $leader['yes'] * 2 + $leader['maybe'])))) {
					$leader = $o;
					if ($o['confirmed']) {
						break;
					}
				}
			}
			$expire = (int)$p['expire'];
			$list[] = [
				'id' => $pid,
				'type' => $p['type'] === 'datePoll' ? 'date' : 'text',
				'title' => (string)$p['title'],
				'owner' => (string)$p['owner'],
				'ownerDisplayName' => $this->principals->getUserDisplayName((string)$p['owner']),
				'created' => (int)$p['created'],
				'expire' => $expire ?: null,
				'closed' => $expire > 0 && $expire <= $now,
				'participants' => count($participants[$pid] ?? []),
				'options' => $opts,
				'leader' => $leader,
				'url' => $this->urlGenerator->getAbsoluteURL('/index.php/apps/polls/vote/' . $pid),
			];
		}
		return $list;
	}
}
