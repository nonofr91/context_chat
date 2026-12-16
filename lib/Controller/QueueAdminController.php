<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContextChat\Controller;

use OCA\ContextChat\Db\QueueActionMapper;
use OCA\ContextChat\Db\QueueContentItemMapper;
use OCA\ContextChat\Db\QueueMapper;
use OCA\ContextChat\Service\ProviderConfigService;
use OCA\ContextChat\Settings\AdminSettings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\DB\Exception;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class QueueAdminController extends OCSController {
	private const LIST_LIMIT = 100;

	public function __construct(
		string $appName,
		IRequest $request,
		private QueueMapper $queueMapper,
		private QueueContentItemMapper $contentItemMapper,
		private QueueActionMapper $actionMapper,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Admin endpoint listing the queue items still inside their lock window
	 * @param int $limit
	 * @return DataResponse
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[ApiRoute(verb: 'GET', url: '/queues/locked')]
	public function getLockedQueueItems(int $limit = self::LIST_LIMIT): DataResponse {
		if ($limit <= 0) {
			return new DataResponse(['message' => 'Parameter limit must be a positive integer'], Http::STATUS_BAD_REQUEST);
		}
		$limit = min($limit, 500);
		try {
			return new DataResponse([
				'files' => array_map(static fn ($file) => [
					'id' => $file->getId(),
					'fileId' => $file->getFileId(),
					'lockedAt' => $file->getLockedAt()?->getTimestamp(),
				], $this->queueMapper->getLockedItems($limit)),
				'contentItems' => array_map(static fn ($item) => [
					'id' => $item->getId(),
					'itemId' => $item->getItemId(),
					'providerKey' => ProviderConfigService::getConfigKey($item->getAppId(), $item->getProviderId()),
					'title' => $item->getTitle(),
					'lockedAt' => $item->getLockedAt()?->getTimestamp(),
				], $this->contentItemMapper->getLockedItems($limit)),
				'actions' => array_map(static fn ($action) => [
					'id' => $action->getId(),
					'type' => $action->getType(),
					'lockedAt' => $action->getLockedAt()?->getTimestamp(),
				], $this->actionMapper->getLockedItems($limit)),
			]);
		} catch (Exception $e) {
			$this->logger->error($e->getMessage(), ['exception' => $e]);
			return new DataResponse([], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Admin endpoint unlocking queue items so they are processed again
	 * @param list<int> $files
	 * @param list<int> $contentItems
	 * @param list<int> $actions
	 * @return DataResponse
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[ApiRoute(verb: 'POST', url: '/queues/unlock')]
	public function unlockQueueItems(array $files = [], array $contentItems = [], array $actions = []): DataResponse {
		try {
			$this->queueMapper->unlock($files);
			$this->contentItemMapper->unlock($contentItems);
			$this->actionMapper->unlock($actions);
			return new DataResponse([
				'unlocked' => [
					'files' => count($files),
					'contentItems' => count($contentItems),
					'actions' => count($actions),
				],
			]);
		} catch (Exception $e) {
			$this->logger->error($e->getMessage(), ['exception' => $e]);
			return new DataResponse([], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	/**
	 * Admin endpoint releasing every queue lock at once
	 * @return DataResponse
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[ApiRoute(verb: 'POST', url: '/queues/unlock-all')]
	public function unlockAllQueueItems(): DataResponse {
		try {
			return new DataResponse([
				'unlocked' => [
					'files' => $this->queueMapper->unlockAll(),
					'contentItems' => $this->contentItemMapper->unlockAll(),
					'actions' => $this->actionMapper->unlockAll(),
				],
			]);
		} catch (Exception $e) {
			$this->logger->error($e->getMessage(), ['exception' => $e]);
			return new DataResponse([], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
