<?php

declare(strict_types=1);

namespace OCA\GestionProjets\AppInfo;

use OCA\GestionProjets\Dashboard\MyTasksWidget;
use OCA\GestionProjets\Listener\CommentsEntityListener;
use OCA\GestionProjets\Listener\FormSubmittedListener;
use OCA\GestionProjets\Listener\GroupDeletedListener;
use OCA\GestionProjets\Listener\UserDeletedListener;
use OCA\GestionProjets\Notification\Notifier;
use OCA\GestionProjets\Reference\ProjectReferenceProvider;
use OCA\GestionProjets\Search\ProjectSearchProvider;
use OCA\GestionProjets\Search\TaskSearchProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Comments\CommentsEntityEvent;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'gestionprojets';

	/** Type d'objet utilisé pour les commentaires et l'activité */
	public const COMMENT_OBJECT_TYPE = 'gestionprojets_task';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerNotifierService(Notifier::class);
		$context->registerDashboardWidget(MyTasksWidget::class);
		$context->registerSearchProvider(ProjectSearchProvider::class);
		$context->registerSearchProvider(TaskSearchProvider::class);
		$context->registerReferenceProvider(ProjectReferenceProvider::class);

		$context->registerEventListener(CommentsEntityEvent::class, CommentsEntityListener::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
		$context->registerEventListener(GroupDeletedEvent::class, GroupDeletedListener::class);
		// Application Formulaires (facultative) : référence par nom de classe, sans dépendance
		$context->registerEventListener(FormSubmittedListener::EVENT, FormSubmittedListener::class);
		// Talk (menu des messages) et Files (action, onglet de la barre latérale)
		$context->registerEventListener(\OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent::class, \OCA\GestionProjets\Listener\IntegrationScriptsListener::class);
		$context->registerEventListener('OCA\\Files\\Event\\LoadAdditionalScriptsEvent', \OCA\GestionProjets\Listener\IntegrationScriptsListener::class);
		$context->registerEventListener('OCA\\Files\\Event\\LoadSidebar', \OCA\GestionProjets\Listener\IntegrationScriptsListener::class);
		// Commandes du bot dans les conversations Talk (!tâche, !statut…)
		$context->registerEventListener(\OCA\GestionProjets\Listener\TalkBotListener::EVENT, \OCA\GestionProjets\Listener\TalkBotListener::class);
		// Source de données pour l'application Analytics (par nom de classe : Analytics est facultative)
		// Dossier du projet : fichiers déposés → pièces jointes (et album Photos)
		foreach ([\OCP\Files\Events\Node\NodeCreatedEvent::class, \OCP\Files\Events\Node\NodeCopiedEvent::class, \OCP\Files\Events\Node\NodeRenamedEvent::class, \OCP\Files\Events\Node\NodeDeletedEvent::class, \OCP\Files\Events\Node\NodeWrittenEvent::class] as $fileEvent) {
			$context->registerEventListener($fileEvent, \OCA\GestionProjets\Listener\FileSyncListener::class);
		}
		// Tables → projet : lignes de la table de suivi
		foreach ([\OCA\GestionProjets\Listener\TablesRowListener::ADDED, \OCA\GestionProjets\Listener\TablesRowListener::UPDATED, \OCA\GestionProjets\Listener\TablesRowListener::DELETED] as $tablesEvent) {
			$context->registerEventListener($tablesEvent, \OCA\GestionProjets\Listener\TablesRowListener::class);
		}
		// Deck → projet : modifications des cartes du tableau associé
		foreach ([\OCA\GestionProjets\Listener\DeckCardListener::CREATED, \OCA\GestionProjets\Listener\DeckCardListener::UPDATED, \OCA\GestionProjets\Listener\DeckCardListener::DELETED] as $deckEvent) {
			$context->registerEventListener($deckEvent, \OCA\GestionProjets\Listener\DeckCardListener::class);
		}
		$context->registerEventListener('OCA\\Analytics\\Datasource\\DatasourceEvent', \OCA\GestionProjets\Listener\AnalyticsDatasourceListener::class);
	}

	public function boot(IBootContext $context): void {
		// Notifications push de la web-app : relais des notifications de l'application aux appareils abonnés
		try {
			\OCP\Server::get(\OCP\Notification\IManager::class)->registerApp(\OCA\GestionProjets\Notification\PushApp::class);
		} catch (\Throwable) {
		}
	}
}
