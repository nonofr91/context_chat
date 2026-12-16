<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContextChat\Tests;

use OCA\ContextChat\Controller\QueueAdminController;
use OCA\ContextChat\Db\QueueAction;
use OCA\ContextChat\Db\QueueActionMapper;
use OCA\ContextChat\Db\QueueContentItem;
use OCA\ContextChat\Db\QueueContentItemMapper;
use OCA\ContextChat\Db\QueueFile;
use OCA\ContextChat\Db\QueueMapper;
use OCP\AppFramework\Http;
use OCP\DB\Exception;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class QueueAdminControllerTest extends TestCase {
	private QueueMapper&MockObject $queueMapper;
	private QueueContentItemMapper&MockObject $contentItemMapper;
	private QueueActionMapper&MockObject $actionMapper;
	private QueueAdminController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->queueMapper = $this->createMock(QueueMapper::class);
		$this->contentItemMapper = $this->createMock(QueueContentItemMapper::class);
		$this->actionMapper = $this->createMock(QueueActionMapper::class);
		$this->controller = new QueueAdminController(
			'context_chat',
			$this->createMock(IRequest::class),
			$this->queueMapper,
			$this->contentItemMapper,
			$this->actionMapper,
			$this->createMock(LoggerInterface::class),
		);
	}

	public function testGetLockedQueueItems(): void {
		$file = new QueueFile();
		$file->setId(7);
		$file->setFileId(42);
		$file->setLockedAt(new \DateTime('2026-12-16 10:00:00'));

		$item = new QueueContentItem();
		$item->setId(3);
		$item->setItemId('page-12');
		$item->setAppId('collectives');
		$item->setProviderId('pages');
		$item->setTitle('A page');
		$item->setLockedAt(new \DateTime('2026-12-16 11:00:00'));

		$action = new QueueAction();
		$action->setId(9);
		$action->setType('update_access');
		$action->setLockedAt(new \DateTime('2026-12-16 12:00:00'));

		$this->queueMapper->method('getLockedItems')->willReturn([$file]);
		$this->contentItemMapper->method('getLockedItems')->willReturn([$item]);
		$this->actionMapper->method('getLockedItems')->willReturn([$action]);

		$data = $this->controller->getLockedQueueItems()->getData();

		$this->assertSame(7, $data['files'][0]['id']);
		$this->assertSame(42, $data['files'][0]['fileId']);
		$this->assertSame('collectives__pages', $data['contentItems'][0]['providerKey']);
		$this->assertSame('A page', $data['contentItems'][0]['title']);
		$this->assertSame('page-12', $data['contentItems'][0]['itemId']);
		$this->assertSame('update_access', $data['actions'][0]['type']);
		$this->assertNotNull($data['files'][0]['lockedAt']);
	}

	public function testGetLockedQueueItemsRejectsBadLimit(): void {
		$response = $this->controller->getLockedQueueItems(0);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testGetLockedQueueItemsHandlesDbError(): void {
		$this->queueMapper->method('getLockedItems')->willThrowException(new Exception('db down'));
		$response = $this->controller->getLockedQueueItems();
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}

	public function testUnlockQueueItems(): void {
		$this->queueMapper->expects($this->once())->method('unlock')->with([1, 2]);
		$this->contentItemMapper->expects($this->once())->method('unlock')->with([5]);
		$this->actionMapper->expects($this->once())->method('unlock')->with([]);

		$data = $this->controller->unlockQueueItems(files: [1, 2], contentItems: [5])->getData();
		$this->assertSame(['files' => 2, 'contentItems' => 1, 'actions' => 0], $data['unlocked']);
	}

	public function testUnlockAllQueueItems(): void {
		$this->queueMapper->expects($this->once())->method('unlockAll')->willReturn(2);
		$this->contentItemMapper->expects($this->once())->method('unlockAll')->willReturn(1);
		$this->actionMapper->expects($this->once())->method('unlockAll')->willReturn(0);

		$data = $this->controller->unlockAllQueueItems()->getData();
		$this->assertSame(['files' => 2, 'contentItems' => 1, 'actions' => 0], $data['unlocked']);
	}
}
