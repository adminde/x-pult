<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCA\XPult\Db\Job;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;

/**
 * What the container needs for a job: the settings for X-Satz and the folders as the user who
 * started the job sees them. The container acts as that user, so these are the paths it
 * reaches through WebDAV.
 */
class JobPayload {
	public function __construct(
		private IRootFolder $rootFolder,
		private Workspaces $workspaces,
		private XSatzSettings $xsatzSettings,
		private ThemeFiles $themeFiles,
		private SoundFonts $soundFonts,
		private IL10N $l,
	) {
	}

	/**
	 * @param ?Job $preview the preview a run was confirmed from
	 * @return array<string, mixed>
	 * @throws InvalidJob when a folder of the job is not in the user's files
	 */
	public function of(Job $job, ?Job $preview = null): array {
		$userFolder = $this->rootFolder->getUserFolder($job->getUserId());
		$path = function (int $fileId) use ($userFolder): ?string {
			$node = $userFolder->getFirstNodeById($fileId);
			return $node instanceof Folder ? $userFolder->getRelativePath($node->getPath()) : null;
		};
		$workspace = $path($job->getWorkspace());
		if ($workspace === null) {
			throw new InvalidJob($this->l->t('The current folder is not in your files any more'));
		}
		$piece = null;
		$pieceId = $job->getPiece();
		if ($pieceId !== null) {
			$piece = $path($pieceId);
			if ($piece === null || dirname($piece) !== $workspace) {
				throw new InvalidJob($this->l->t('The piece is no folder of the current folder any more'));
			}
		}
		$document = $this->workspaces->get($job->getWorkspace());
		$sections = [];
		foreach ($document['sections'] as $section) {
			$sectionPath = $path($section['fileId']);
			if ($sectionPath === null) {
				throw new InvalidJob($this->l->t('The folder of the section %s is not in your files', [$section['name']]));
			}
			$sections[$section['name']] = $sectionPath;
		}
		$archive = null;
		if ($job->getAction() === Job::ARCHIVE) {
			if ($document['archiveFolder'] === null) {
				throw new InvalidJob($this->l->t('Choose the archive folder in the settings first'));
			}
			$archive = $path($document['archiveFolder']);
			if ($archive === null) {
				throw new InvalidJob($this->l->t('The archive folder is not in your files'));
			}
		}
		return [
			'id' => $job->getId(),
			'action' => $job->getAction(),
			'mode' => $job->getMode(),
			'user' => $job->getUserId(),
			'workspace' => $workspace,
			'piece' => $piece,
			'archive' => $archive,
			'sections' => (object)$sections,
			'musicxmlPath' => $document['names']['musicxmlPath'],
			'settings' => json_decode($this->xsatzSettings->json($job->getWorkspace()), false, 512, JSON_THROW_ON_ERROR),
			'pictures' => [
				'logo' => $this->picture($job->getWorkspace(), 'logo'),
				'cover' => $this->picture($job->getWorkspace(), 'cover'),
			],
			// The container fetches those the sound plays, and again when one changed.
			'soundfonts' => $this->soundFonts->list(),
			'preview' => $preview?->resultData(),
		];
	}

	/**
	 * The logo or the cover, base64 encoded: small enough to come with the job, which saves
	 * the container a request.
	 *
	 * @return ?array{name: string, data: string}
	 */
	private function picture(int $workspace, string $kind): ?array {
		$picture = $this->themeFiles->get($workspace, $kind);
		return $picture === null ? null : ['name' => $picture['name'], 'data' => base64_encode($picture['data'])];
	}
}
