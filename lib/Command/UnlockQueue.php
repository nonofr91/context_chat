<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ContextChat\Command;

use OCA\ContextChat\Db\QueueActionMapper;
use OCA\ContextChat\Db\QueueContentItemMapper;
use OCA\ContextChat\Db\QueueMapper;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class UnlockQueue extends Command {

	public function __construct(
		private QueueMapper $queueMapper,
		private QueueContentItemMapper $contentItemMapper,
		private QueueActionMapper $actionMapper,
	) {
		parent::__construct();
	}

	protected function configure() {
		$this->setName('context_chat:unlock-queue')
			->setDescription(
				'Release the lock of every queued item so it is handed to context_chat_backend again'
				. ' instead of waiting for the lock to expire (one day).'
			);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$files = $this->queueMapper->unlockAll();
			$contentItems = $this->contentItemMapper->unlockAll();
			$actions = $this->actionMapper->unlockAll();
		} catch (\Throwable $e) {
			$output->writeln('<error>Unlock failed: ' . $e->getMessage() . '</error>');
			return 1;
		}
		$output->writeln('<info>Unlocked ' . $files . ' document(s), ' . $contentItems . ' content item(s) and ' . $actions . ' action(s).</info>');
		return 0;
	}
}
