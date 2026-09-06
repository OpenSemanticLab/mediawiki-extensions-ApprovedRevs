<?php
/**
 * Handles the 'approveall' action: approve the latest revision of a page and
 * the current version of every file it embeds.
 *
 * A page and the files it embeds are reviewed together, since both decide what
 * a reader sees.
 *
 * The latest revision rather than the one on screen: a file is embedded by name
 * and not by version, so no revision of the page pins a file version, and only
 * the latest of each can be approved as a set. The link says so.
 *
 * A file that cannot be approved is reported and does not block the rest.
 *
 * @ingroup ApprovedRevs
 */

class ARApproveAllAction extends Action {

	/**
	 * Return the name of the action this object responds to
	 * @return string lowercase
	 */
	public function getName() {
		return 'approveall';
	}

	/** @inheritDoc */
	public function doesWrites() {
		return true;
	}

	/**
	 * The main action entry point. Do all output for display and send it
	 * to the context output.
	 */
	public function show() {
		$title = $this->getTitle();
		if ( !ApprovedRevs::pageIsApprovable( $title ) ) {
			return true;
		}

		$user = $this->getUser();
		if ( !ApprovedRevs::userCanApprove( $user, $title ) ) {
			return true;
		}

		// This approves a page and every file it embeds, so it must not be
		// reachable by loading a URL. An image tag pointing here would
		// otherwise approve everything for any reviewer who saw it.
		$request = $this->getRequest();
		if ( !$user->matchEditToken( $request->getVal( 'token' ), 'approveall' ) ) {
			$this->getOutput()->addHTML( Html::errorBox(
				wfMessage( 'sessionfailure' )->escaped()
			) );
			$this->getArticle()->view();
			return true;
		}

		$out = $this->getOutput();

		$revisionID = $title->getLatestRevID();
		$alreadyApproved = ApprovedRevs::getApprovedRevID( $title ) == $revisionID;

		if ( !$alreadyApproved ) {
			ApprovedRevs::setApprovedRevID( $title, $revisionID, $user );
			$out->addHTML( Html::successBox( wfMessage( 'approvedrevs-approvesuccess' )->escaped() ) );
		}

		// Read after approving. Approving rewrites the link tables, so this is
		// the file set of the revision now approved rather than of the one it
		// replaced. A file added by that revision would otherwise be left
		// unapproved on a page that now embeds it.
		$files = ApprovedRevs::getEmbeddedFiles( $title );

		[ $approved, $skipped ] = $this->approveFiles( $files, $user );

		if ( $approved !== [] ) {
			$out->addHTML( Html::successBox(
				wfMessage( 'approvedrevs-approveattachmentssuccess' )
					->numParams( count( $approved ) )
					->rawParams( $this->getLanguage()->listToText( $approved ) )
					->escaped()
			) );
		}
		if ( $skipped !== [] ) {
			$out->addHTML( Html::warningBox(
				wfMessage( 'approvedrevs-approveattachmentsskipped' )
					->numParams( count( $skipped ) )
					->rawParams( $this->getLanguage()->listToText( $skipped ) )
					->escaped()
			) );
		}

		// The purge seems to be needed when the latest version is
		// approved - at least when the Cargo extension is being used.
		$this->getWikiPage()->doPurge();
		$this->getArticle()->view();
	}

	/**
	 * Approve the current version of each embedded file.
	 *
	 * @param Title[] $files
	 * @param User $user
	 * @return array{0:string[],1:string[]} Links to what was approved, and to
	 *   what was left alone.
	 */
	private function approveFiles( array $files, $user ) {
		$approved = [];
		$skipped = [];

		$services = MediaWiki\MediaWikiServices::getInstance();
		$repoGroup = $services->getRepoGroup();
		$linkRenderer = $services->getLinkRenderer();

		foreach ( $files as $attachment ) {
			$name = $linkRenderer->makeLink(
				$attachment,
				ApprovedRevs::getDisplayTitle( $attachment )
			);

			if ( !ApprovedRevs::fileIsApprovable( $attachment )
				|| !ApprovedRevs::userCanApprove( $user, $attachment )
			) {
				$skipped[] = $name;
				continue;
			}

			// A file is approved by version, identified by timestamp and hash,
			// so the file itself is needed and not only its page.
			$file = $repoGroup->findFile( $attachment );
			if ( !$file || !$file->exists() ) {
				$skipped[] = $name;
				continue;
			}

			ApprovedRevs::setApprovedFileInDB(
				$attachment, $file->getTimestamp(), $file->getSha1(), $user
			);
			$approved[] = $name;
		}

		return [ $approved, $skipped ];
	}

}
