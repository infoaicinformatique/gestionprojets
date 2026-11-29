<?php

declare(strict_types=1);

namespace OCA\GestionProjets\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Table gp_reports : rapport d'intervention signé (travaux, pièces, temps, photos, signature du client, PDF).
 *
 * @method int|null getProjectId()
 * @method void setProjectId(int|null $projectId)
 * @method int|null getTaskId()
 * @method void setTaskId(int|null $taskId)
 * @method int|null getEquipmentId()
 * @method void setEquipmentId(int|null $equipmentId)
 * @method string|null getNumber()
 * @method void setNumber(string|null $number)
 * @method string|null getAuthor()
 * @method void setAuthor(string|null $author)
 * @method string|null getWorkDone()
 * @method void setWorkDone(string|null $workDone)
 * @method string|null getParts()
 * @method void setParts(string|null $parts)
 * @method float|null getHours()
 * @method void setHours(float|null $hours)
 * @method string|null getPhotosBefore()
 * @method void setPhotosBefore(string|null $photosBefore)
 * @method string|null getPhotosAfter()
 * @method void setPhotosAfter(string|null $photosAfter)
 * @method string|null getClientName()
 * @method void setClientName(string|null $clientName)
 * @method string|null getClientEmail()
 * @method void setClientEmail(string|null $clientEmail)
 * @method bool|null getClientAbsent()
 * @method void setClientAbsent(bool|null $clientAbsent)
 * @method string|null getSignature()
 * @method void setSignature(string|null $signature)
 * @method int|null getSignedAt()
 * @method void setSignedAt(int|null $signedAt)
 * @method int|null getPdfFileId()
 * @method void setPdfFileId(int|null $pdfFileId)
 * @method int|null getPdfAttachmentId()
 * @method void setPdfAttachmentId(int|null $pdfAttachmentId)
 * @method string|null getSentTo()
 * @method void setSentTo(string|null $sentTo)
 * @method int|null getSentAt()
 * @method void setSentAt(int|null $sentAt)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int|null $createdAt)
 */
class Report extends Entity {
	protected $projectId = null;
	protected $taskId = null;
	protected $equipmentId = null;
	protected $number = null;
	protected $author = null;
	protected $workDone = null;
	protected $parts = null;
	protected $hours = null;
	protected $photosBefore = null;
	protected $photosAfter = null;
	protected $clientName = null;
	protected $clientEmail = null;
	protected $clientAbsent = null;
	protected $signature = null;
	protected $signedAt = null;
	protected $pdfFileId = null;
	protected $pdfAttachmentId = null;
	protected $sentTo = null;
	protected $sentAt = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('taskId', 'integer');
		$this->addType('equipmentId', 'integer');
		$this->addType('hours', 'float');
		$this->addType('clientAbsent', 'boolean');
		$this->addType('signedAt', 'integer');
		$this->addType('pdfFileId', 'integer');
		$this->addType('pdfAttachmentId', 'integer');
		$this->addType('sentAt', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
