<?php
/**
 * The Semantic MediaWiki side of file approval.
 *
 * Registers one property, "File approval status", saying whether the
 * files a page embeds are approved at their current version.
 *
 * A property of its own rather than a change to "Approval status", which
 * answers a question about the page's own revisions. Folding files into it
 * would change the answer to every existing query.
 *
 * Registered only when Semantic MediaWiki is present and file approval is
 * switched on.
 *
 * @ingroup ApprovedRevs
 */

class ApprovedRevsSemanticHooks {

	public const PROPERTY_ID = '__ar_file_status';

	/**
	 * Hook: SMW::Property::initProperties
	 *
	 * @param SMW\PropertyRegistry $registry
	 * @return bool
	 */
	public static function onInitProperties( $registry ) {
		global $egApprovedRevsApproveFilesWithPage;

		if ( !$egApprovedRevsApproveFilesWithPage ) {
			return true;
		}

		// Visible but not annotable: the value is computed, so a page must not
		// be able to assert its own.
		$registry->registerProperty( self::PROPERTY_ID, '_txt', 'File approval status', true, false );

		return true;
	}

	/**
	 * Hook: SMW::Store::BeforeDataUpdateComplete
	 *
	 * @param SMW\Store $store
	 * @param SMW\SemanticData $semanticData
	 * @return bool
	 */
	public static function onBeforeDataUpdateComplete( $store, $semanticData ) {
		global $egApprovedRevsApproveFilesWithPage;

		if ( !$egApprovedRevsApproveFilesWithPage ) {
			return true;
		}

		$title = $semanticData->getSubject()->getTitle();
		if ( $title === null || !ApprovedRevs::pageIsApprovable( $title ) ) {
			return true;
		}

		$files = ApprovedRevs::getEmbeddedFiles( $title );
		if ( $files === [] ) {
			// A page embedding nothing has no file status to report.
			return true;
		}

		$status = ApprovedRevs::getUnapprovedFiles( $files ) === [] ? 'approved' : 'pending';

		$semanticData->addPropertyObjectValue(
			new SMW\DIProperty( self::PROPERTY_ID ),
			new SMWDIBlob( $status )
		);

		return true;
	}

}
