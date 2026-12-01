<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Table gp_projects
 *
 * @method string|null getName()
 * @method void setName(string|null $name)
 * @method string|null getCode()
 * @method void setCode(string|null $code)
 * @method string|null getDescription()
 * @method void setDescription(string|null $description)
 * @method string|null getColor()
 * @method void setColor(string|null $color)
 * @method string|null getStatus()
 * @method void setStatus(string|null $status)
 * @method string|null getStartDate()
 * @method void setStartDate(string|null $startDate)
 * @method string|null getEndDate()
 * @method void setEndDate(string|null $endDate)
 * @method float|null getBudget()
 * @method void setBudget(float|null $budget)
 * @method string|null getBudgetAlerts()
 * @method void setBudgetAlerts(string|null $budgetAlerts)
 * @method float|null getBillingRate()
 * @method void setBillingRate(float|null $billingRate)
 * @method bool|null getIsTemplate()
 * @method void setIsTemplate(bool|null $isTemplate)
 * @method string|null getHiddenModules()
 * @method void setHiddenModules(string|null $hiddenModules)
 * @method string|null getOwnerId()
 * @method void setOwnerId(string|null $ownerId)
 * @method int|null getFolderId()
 * @method void setFolderId(int|null $folderId)
 * @method string|null getFolderOwner()
 * @method void setFolderOwner(string|null $folderOwner)
 * @method string|null getPhotosAlbum()
 * @method void setPhotosAlbum(string|null $photosAlbum)
 * @method string|null getPhotosOwner()
 * @method void setPhotosOwner(string|null $photosOwner)
 * @method string|null getCospendProjectId()
 * @method void setCospendProjectId(string|null $cospendProjectId)
 * @method int|null getBookmarksFolderId()
 * @method void setBookmarksFolderId(int|null $bookmarksFolderId)
 * @method string|null getBookmarksOwner()
 * @method void setBookmarksOwner(string|null $bookmarksOwner)
 * @method int|null getMapFolderId()
 * @method void setMapFolderId(int|null $mapFolderId)
 * @method string|null getNewsFeeds()
 * @method void setNewsFeeds(string|null $newsFeeds)
 * @method int|null getFormId()
 * @method void setFormId(int|null $formId)
 * @method string|null getFormHash()
 * @method void setFormHash(string|null $formHash)
 * @method int|null getTableId()
 * @method void setTableId(int|null $tableId)
 * @method int|null getCollectiveId()
 * @method void setCollectiveId(int|null $collectiveId)
 * @method string|null getCollectivePath()
 * @method void setCollectivePath(string|null $collectivePath)
 * @method int|null getDeckBoardId()
 * @method void setDeckBoardId(int|null $deckBoardId)
 * @method string|null getWidgetToken()
 * @method void setWidgetToken(string|null $widgetToken)
 * @method string|null getMatrixRoomId()
 * @method void setMatrixRoomId(string|null $matrixRoomId)
 * @method string|null getMattermostChannelId()
 * @method void setMattermostChannelId(string|null $mattermostChannelId)
 * @method string|null getMattermostChannelUrl()
 * @method void setMattermostChannelUrl(string|null $mattermostChannelUrl)
 * @method int|null getBaselineId()
 * @method void setBaselineId(int|null $baselineId)
 * @method string|null getRocketchatRoomId()
 * @method void setRocketchatRoomId(string|null $rocketchatRoomId)
 * @method string|null getRocketchatRoomUrl()
 * @method void setRocketchatRoomUrl(string|null $rocketchatRoomUrl)
 * @method string|null getTalkToken()
 * @method void setTalkToken(string|null $talkToken)
 * @method string|null getCalendarToken()
 * @method void setCalendarToken(string|null $calendarToken)
 * @method bool|null getArchived()
 * @method void setArchived(bool|null $archived)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 * @method int|null getUpdatedAt()
 * @method void setUpdatedAt(int|null $updatedAt)
 */
class Project extends Entity implements JsonSerializable {
	protected $name = null;
	protected $code = null;
	protected $description = null;
	protected $color = null;
	protected $status = null;
	protected $startDate = null;
	protected $endDate = null;
	protected $budget = null;
	protected $budgetAlerts = null;
	protected $billingRate = null;
	protected $isTemplate = null;
	protected $hiddenModules = null;
	protected $ownerId = null;
	protected $folderId = null;
	protected $folderOwner = null;
	protected $talkToken = null;
	protected $matrixRoomId = null;
	protected $mattermostChannelId = null;
	protected $mattermostChannelUrl = null;
	protected $rocketchatRoomId = null;
	protected $baselineId = null;
	protected $rocketchatRoomUrl = null;
	protected $widgetToken = null;
	protected $deckBoardId = null;
	protected $collectiveId = null;
	protected $formId = null;
	protected $photosAlbum = null;
	protected $photosOwner = null;
	protected $cospendProjectId = null;
	protected $bookmarksFolderId = null;
	protected $bookmarksOwner = null;
	protected $mapFolderId = null;
	protected $newsFeeds = null;
	protected $formHash = null;
	protected $tableId = null;
	protected $collectivePath = null;
	protected $calendarToken = null;
	protected $archived = null;
	protected $createdAt = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('name', 'string');
		$this->addType('code', 'string');
		$this->addType('description', 'string');
		$this->addType('color', 'string');
		$this->addType('status', 'string');
		$this->addType('startDate', 'string');
		$this->addType('endDate', 'string');
		$this->addType('budget', 'float');
		$this->addType('budgetAlerts', 'string');
		$this->addType('billingRate', 'float');
		$this->addType('isTemplate', 'boolean');
		$this->addType('ownerId', 'string');
		$this->addType('folderId', 'integer');
		$this->addType('folderOwner', 'string');
		$this->addType('talkToken', 'string');
		$this->addType('matrixRoomId', 'string');
		$this->addType('mattermostChannelId', 'string');
		$this->addType('mattermostChannelUrl', 'string');
		$this->addType('rocketchatRoomId', 'string');
		$this->addType('baselineId', 'integer');
		$this->addType('rocketchatRoomUrl', 'string');
		$this->addType('widgetToken', 'string');
		$this->addType('deckBoardId', 'integer');
		$this->addType('collectiveId', 'integer');
		$this->addType('formId', 'integer');
		$this->addType('photosAlbum', 'string');
		$this->addType('photosOwner', 'string');
		$this->addType('cospendProjectId', 'string');
		$this->addType('bookmarksFolderId', 'integer');
		$this->addType('bookmarksOwner', 'string');
		$this->addType('mapFolderId', 'integer');
		$this->addType('formHash', 'string');
		$this->addType('tableId', 'integer');
		$this->addType('collectivePath', 'string');
		$this->addType('calendarToken', 'string');
		$this->addType('archived', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	/**
	 * @return list<array{url: string, title: string}>
	 */
	public function getNewsFeedList(): array {
		$list = json_decode((string)$this->newsFeeds, true);
		return is_array($list) ? array_values(array_filter($list, static fn ($f) => is_array($f) && isset($f['url']))) : [];
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'name' => $this->name,
			'code' => $this->code,
			'description' => $this->description,
			'color' => $this->color,
			'status' => $this->status,
			'startDate' => $this->startDate,
			'endDate' => $this->endDate,
			'budget' => $this->budget,
			'billingRate' => $this->billingRate,
			'isTemplate' => $this->isTemplate,
			'hiddenModules' => json_decode((string)$this->hiddenModules, true) ?: [],
			'ownerId' => $this->ownerId,
			'folderId' => $this->folderId,
			'talkToken' => $this->talkToken,
			'matrixRoomId' => $this->matrixRoomId,
			'mattermostChannelId' => $this->mattermostChannelId,
			'rocketchatRoomId' => $this->rocketchatRoomId,
			'baselineId' => $this->baselineId,
			'deckBoardId' => $this->deckBoardId,
			'collectiveId' => $this->collectiveId,
			'formId' => $this->formId,
			'photosAlbum' => $this->photosAlbum,
			'photosOwner' => $this->photosOwner,
			'cospendProjectId' => $this->cospendProjectId,
			'bookmarksFolderId' => $this->bookmarksFolderId,
			'bookmarksOwner' => $this->bookmarksOwner,
			'mapFolderId' => $this->mapFolderId,
			'newsFeeds' => $this->getNewsFeedList(),
			'tableId' => $this->tableId,
			'archived' => $this->archived,
			'createdAt' => $this->createdAt,
			'updatedAt' => $this->updatedAt,
		];
	}
}
