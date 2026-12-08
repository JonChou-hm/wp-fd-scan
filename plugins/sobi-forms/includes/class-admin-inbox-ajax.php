<?php
/**
 * Submissions inbox — AJAX API for the React admin app.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * JSON endpoints for inbox list, detail, and mutations.
 */
class Sobiforms_Admin_Inbox_Ajax {

	const NONCE_ACTION = 'sobiforms_inbox';

	/**
	 * Register wp_ajax handlers.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		$handlers = array(
			'sobiforms_inbox_list'        => 'ajax_list',
			'sobiforms_inbox_detail'      => 'ajax_detail',
			'sobiforms_inbox_mark_read'   => 'ajax_mark_read',
			'sobiforms_inbox_mark_unread' => 'ajax_mark_unread',
			'sobiforms_inbox_toggle_star' => 'ajax_toggle_star',
			'sobiforms_inbox_mark_spam'   => 'ajax_mark_spam',
			'sobiforms_inbox_mark_not_spam' => 'ajax_mark_not_spam',
			'sobiforms_inbox_save_note'   => 'ajax_save_note',
			'sobiforms_inbox_delete'      => 'ajax_delete',
			'sobiforms_inbox_restore'    => 'ajax_restore',
			'sobiforms_inbox_bulk'        => 'ajax_bulk',
			'sobiforms_inbox_mark_all_read' => 'ajax_mark_all_read',
			'sobiforms_inbox_purge'       => 'ajax_purge',
		);

		foreach ( $handlers as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			// Portal viewers are logged-out WP users — same handlers, actor-gated.
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}
	}

	/**
	 * Bootstrap payload for window.sobiformsInbox.
	 *
	 * @param string $surface 'admin' | 'portal'.
	 * @return array
	 */
	public static function get_bootstrap_config( $surface = 'admin' ) {
		$surface = ( 'portal' === $surface ) ? 'portal' : 'admin';
		$ctx     = Sobiforms_Admin::get_submissions_inbox_context();

		$outbound_from = Sobiforms_Mail::get_outbound_from();
		$can_export    = false;
		if ( 'portal' === $surface ) {
			$actor      = Sobiforms_Inbox_Actor::current();
			$can_export = $actor && $actor->is_portal_viewer() && $actor->can_export();
		}

		return array(
			'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
			'nonce'              => wp_create_nonce( self::NONCE_ACTION ),
			'perPage'            => Sobiforms_Admin::SUBMISSIONS_INBOX_PER_PAGE,
			'adminUrl'           => admin_url(),
			'createFormUrl'      => ( 'portal' === $surface ) ? '' : admin_url( 'admin.php?page=sobiforms-forms&action=edit' ),
			'surface'            => $surface,
			'hideAssign'         => ( 'portal' === $surface ),
			'hidePromotionalUi'  => Sobiforms_Branding::hide_promotional_ui() || ( 'portal' === $surface ),
			'canExport'          => $can_export,
			'replyFromEmail'     => (string) ( $outbound_from['email'] ?? '' ),
			'replyFromName'      => (string) ( $outbound_from['name'] ?? '' ),
			'features'           => array(
				'advanced_inbox'  => sobiforms_has_feature( 'advanced_inbox' ),
				'inbox_tags'      => Sobiforms_Inbox_Pro_Settings::tags_enabled(),
				'inbox_activity'  => Sobiforms_Inbox_Pro_Settings::activity_enabled(),
				'inbox_statuses'  => Sobiforms_Inbox_Pro_Settings::statuses_enabled(),
				'inbox_replies'   => Sobiforms_Inbox_Pro_Settings::replies_enabled(),
			),
			'tags'               => self::serialize_tag_catalog(),
			'strings'            => self::get_i18n_strings(),
			'initial'            => self::serialize_page_state( $ctx ),
		);
	}

	/**
	 * Localized UI strings for the inbox React app.
	 *
	 * @return array
	 */
	public static function get_i18n_strings() {
		return array(
			'inbox'                    => __( 'Inbox', 'sobi-forms' ),
			'read'                     => __( 'Read', 'sobi-forms' ),
			'unread'                   => __( 'Unread', 'sobi-forms' ),
			'starred'                  => __( 'Starred', 'sobi-forms' ),
			'spam'                     => __( 'Spam', 'sobi-forms' ),
			'trashed'                  => __( 'Trashed', 'sobi-forms' ),
			'restore'                  => __( 'Restore', 'sobi-forms' ),
			'deletePermanently'        => __( 'Delete permanently', 'sobi-forms' ),
			'allForms'                 => __( 'All forms', 'sobi-forms' ),
			'filterByForm'             => __( 'Filter by form', 'sobi-forms' ),
			'search'                   => __( 'Search', 'sobi-forms' ),
			'searchLabel'              => __( 'Search submissions', 'sobi-forms' ),
			'searchSuggestPlaceholder' => __( 'Search or filter…', 'sobi-forms' ),
			/* translators: %s: search query typed by the user. */
			'searchSuggestKeyword'     => __( 'Search for “%s”', 'sobi-forms' ),
			'searchSuggestStatuses'    => __( 'Statuses', 'sobi-forms' ),
			'searchSuggestTags'        => __( 'Tags', 'sobi-forms' ),
			'searchSuggestForms'       => __( 'Forms', 'sobi-forms' ),
			'chipStatus'               => __( 'status', 'sobi-forms' ),
			'chipTag'                  => __( 'tag', 'sobi-forms' ),
			'chipForm'                 => __( 'form', 'sobi-forms' ),
			'chipSearch'               => __( 'search', 'sobi-forms' ),
			'allStatuses'              => __( 'All statuses', 'sobi-forms' ),
			'allTags'                  => __( 'All tags', 'sobi-forms' ),
			'selectAllPage'            => __( 'Select all on this page', 'sobi-forms' ),
			'selectionOptions'         => __( 'Selection options', 'sobi-forms' ),
			'selectAll'                => __( 'All', 'sobi-forms' ),
			'selectNone'               => __( 'None', 'sobi-forms' ),
			'selectNotStarred'         => __( 'Not starred', 'sobi-forms' ),
			'selectNotSpam'            => __( 'Not spam', 'sobi-forms' ),
			'markRead'                 => __( 'Mark as read', 'sobi-forms' ),
			'markUnread'               => __( 'Mark as unread', 'sobi-forms' ),
			'markSpam'                 => __( 'Mark as spam', 'sobi-forms' ),
			'notSpam'                  => __( 'Not spam', 'sobi-forms' ),
			'delete'                   => __( 'Delete', 'sobi-forms' ),
			'moreActions'              => __( 'More actions', 'sobi-forms' ),
			'markAllRead'              => __( 'Mark all as read', 'sobi-forms' ),
			'purgeAll'                 => __( 'Move all matching to trash', 'sobi-forms' ),
			'previousPage'             => __( 'Previous page', 'sobi-forms' ),
			'nextPage'                 => __( 'Next page', 'sobi-forms' ),
			/* translators: 1: range start, 2: range end, 3: total count. */
			'range'                    => __( '%1$s–%2$s of %3$s', 'sobi-forms' ),
			'submissionsList'          => __( 'Submissions list', 'sobi-forms' ),
			'submissionDetail'         => __( 'Submission detail', 'sobi-forms' ),
			'resizeList'               => __( 'Resize submission list', 'sobi-forms' ),
			'starSubmission'           => __( 'Star submission', 'sobi-forms' ),
			'unstarSubmission'         => __( 'Unstar submission', 'sobi-forms' ),
			'noFilterMatches'          => __( 'No submissions match your filters', 'sobi-forms' ),
			'clearFilters'             => __( 'Clear filters', 'sobi-forms' ),
			'noSubmissionsYet'         => __( 'No submissions yet', 'sobi-forms' ),
			'noSubmissionsHint'        => __( 'Entries appear here when forms save to the database.', 'sobi-forms' ),
			'selectSubmission'         => __( 'Select a submission', 'sobi-forms' ),
			'selectSubmissionHint'     => __( 'Pick one from the list.', 'sobi-forms' ),
			'createForm'               => __( 'Create a form', 'sobi-forms' ),
			'leaveReview'              => __( 'Leave a review', 'sobi-forms' ),
			'getHelp'                  => __( 'Get help', 'sobi-forms' ),
			'shareIdea'                => __( 'Share an idea', 'sobi-forms' ),
			'submissionViews'          => __( 'Submission views', 'sobi-forms' ),
			'submissionNotFound'       => __( 'Submission not found.', 'sobi-forms' ),
			'noFieldData'              => __( 'No field data stored.', 'sobi-forms' ),
			'details'                  => __( 'Details', 'sobi-forms' ),
			'date'                     => __( 'Date', 'sobi-forms' ),
			'form'                     => __( 'Form', 'sobi-forms' ),
			'source'                   => __( 'Source', 'sobi-forms' ),
			'sourceNotRecorded'        => __( 'Not recorded', 'sobi-forms' ),
			'adminNote'                => __( 'Admin note', 'sobi-forms' ),
			'adminNotePlaceholder'     => __( 'Add a private note…', 'sobi-forms' ),
			'saveNote'                 => __( 'Save note', 'sobi-forms' ),
			'download'                 => __( 'Download', 'sobi-forms' ),
			'copyEmail'                => __( 'Copy email', 'sobi-forms' ),
			'copied'                   => __( 'Copied', 'sobi-forms' ),
			'checkboxYes'              => __( 'Yes', 'sobi-forms' ),
			'checkboxNotChecked'       => __( 'Not checked', 'sobi-forms' ),
			'confirmDeleteSelected'    => __( 'Delete selected submissions permanently?', 'sobi-forms' ),
			'confirmDeleteAll'         => __( 'Delete all matching submissions permanently?', 'sobi-forms' ),
			'confirmMarkAllRead'       => __( 'Mark all submissions matching the current filters as read?', 'sobi-forms' ),
			'toastMovedToTrash'        => __( 'Moved to trash.', 'sobi-forms' ),
			'toastBulkMovedToTrash'    => __( 'Selected submissions moved to trash.', 'sobi-forms' ),
			'toastAllMovedToTrash'     => __( 'Matching submissions moved to trash.', 'sobi-forms' ),
			'toastRestored'            => __( 'Submission restored.', 'sobi-forms' ),
			'toastBulkRestored'        => __( 'Selected submissions restored.', 'sobi-forms' ),
			'toastDeletedPermanently'  => __( 'Submission deleted permanently.', 'sobi-forms' ),
			'toastBulkDeletedPermanently' => __( 'Selected submissions deleted permanently.', 'sobi-forms' ),
			'toastAllDeletedPermanently' => __( 'Matching submissions deleted permanently.', 'sobi-forms' ),
			'toastRestoreError'        => __( 'Could not restore submission.', 'sobi-forms' ),
			'toastPurged'              => __( 'Matching submissions have been deleted.', 'sobi-forms' ),
			'toastDeleted'             => __( 'Submission deleted.', 'sobi-forms' ),
			'toastDeleteError'         => __( 'Could not delete submission.', 'sobi-forms' ),
			'toastMarkedRead'          => __( 'Submission marked as read.', 'sobi-forms' ),
			'toastMarkReadError'       => __( 'Could not mark submission as read.', 'sobi-forms' ),
			'toastMarkedAllRead'       => __( 'All submissions marked as read.', 'sobi-forms' ),
			'toastMarkedUnread'        => __( 'Submission marked as unread.', 'sobi-forms' ),
			'toastMarkUnreadError'     => __( 'Could not mark submission as unread.', 'sobi-forms' ),
			'toastMarkedNotSpam'       => __( 'Submission marked as not spam.', 'sobi-forms' ),
			'toastMarkNotSpamError'    => __( 'Could not mark submission as not spam.', 'sobi-forms' ),
			'toastMarkedSpam'          => __( 'Submission marked as spam.', 'sobi-forms' ),
			'toastMarkSpamError'       => __( 'Could not mark submission as spam.', 'sobi-forms' ),
			'toastNoteSaved'           => __( 'Note saved.', 'sobi-forms' ),
			'toastNoteError'           => __( 'Could not save note.', 'sobi-forms' ),
			'timelineNotes'            => __( 'Notes', 'sobi-forms' ),
			'timelineNotesEmpty'       => __( 'No notes yet.', 'sobi-forms' ),
			'timelineActivity'         => __( 'Activity', 'sobi-forms' ),
			'timelineEmpty'            => __( 'No activity yet.', 'sobi-forms' ),
			'timelineAddNote'            => __( 'Add note', 'sobi-forms' ),
			'timelineUpdateNote'         => __( 'Update note', 'sobi-forms' ),
			'timelineAddNotePlaceholder' => __( 'Write a note…', 'sobi-forms' ),
			'timelineNoteAdded'        => __( 'Note added.', 'sobi-forms' ),
			'timelineNoteAddError'     => __( 'Could not add note.', 'sobi-forms' ),
			'timelineEventNote'        => __( 'Note', 'sobi-forms' ),
			'timelineEventUnknown'     => __( 'Activity', 'sobi-forms' ),
			'timelineSingleNote'       => __( '1 note', 'sobi-forms' ),
			'tags'                     => __( 'Tags', 'sobi-forms' ),
			'tagsFilterLabel'          => __( 'Filter by tag', 'sobi-forms' ),
			'tagsAdd'                  => __( 'Add tag', 'sobi-forms' ),
			'tagsRemove'               => __( 'Remove tag', 'sobi-forms' ),
			'tagsBulkAdd'              => __( 'Add tag to selected', 'sobi-forms' ),
			'tagsBulkRemove'           => __( 'Remove tag from selected', 'sobi-forms' ),
			'tagsSelectTag'            => __( 'Select a tag', 'sobi-forms' ),
			'tagsInputHint'            => __( 'Separate with commas or the Enter key.', 'sobi-forms' ),
			'tagsSuggestions'          => __( 'Tag suggestions', 'sobi-forms' ),
			/* translators: %s: tag name typed by the user. */
			'tagsCreateSuggestion'     => __( 'Add tag “%s”', 'sobi-forms' ),
			'timelineTagAdded'         => __( 'added tag', 'sobi-forms' ),
			'timelineTagRemoved'       => __( 'removed tag', 'sobi-forms' ),
			'timelineStatusChanged'=> __( 'changed status', 'sobi-forms' ),
			'statusesFilterLabel'  => __( 'Filter by status', 'sobi-forms' ),
			'statusMarkAs'         => __( 'Mark as', 'sobi-forms' ),
			'statusChange'         => __( 'Change status', 'sobi-forms' ),
			'statusBulk'           => __( 'Set status', 'sobi-forms' ),
			'toastStatusChanged'   => __( 'Status updated.', 'sobi-forms' ),
			'toastStatusError'     => __( 'Could not update status.', 'sobi-forms' ),
			'toastBulkStatus'      => __( 'Status updated on selected submissions.', 'sobi-forms' ),
			'toastTagApplied'          => __( 'Tag applied.', 'sobi-forms' ),
			'toastTagRemoved'          => __( 'Tag removed.', 'sobi-forms' ),
			'toastTagError'            => __( 'Could not update tags.', 'sobi-forms' ),
			'toastBulkTagged'          => __( 'Tag applied to selected submissions.', 'sobi-forms' ),
			'toastBulkUntagged'        => __( 'Tag removed from selected submissions.', 'sobi-forms' ),
			'toastBulkError'           => __( 'Could not complete the bulk action.', 'sobi-forms' ),
			'toastBulkDeleted'         => __( 'Selected submissions deleted.', 'sobi-forms' ),
			'toastBulkMarkedRead'      => __( 'Selected submissions marked as read.', 'sobi-forms' ),
			'toastBulkMarkedUnread'    => __( 'Selected submissions marked as unread.', 'sobi-forms' ),
			'toastBulkStarred'         => __( 'Selected submissions starred.', 'sobi-forms' ),
			'toastBulkUnstarred'       => __( 'Selected submissions unstarred.', 'sobi-forms' ),
			'toastBulkMarkedSpam'      => __( 'Selected submissions marked as spam.', 'sobi-forms' ),
			'toastBulkMarkedNotSpam'   => __( 'Selected submissions marked as not spam.', 'sobi-forms' ),
			'reviewsUrl'               => Sobiforms_Marketing_Urls::wporg_reviews_url( 'inbox-empty' ),
			'forumUrl'                 => Sobiforms_Marketing_Urls::wporg_forum_url( 'inbox-empty' ),
			'roadmapUrl'               => Sobiforms_Marketing_Urls::roadmap_submit_url( 'inbox-empty' ),
			'reply'                    => __( 'Reply', 'sobi-forms' ),
			'replyTo'                  => __( 'To', 'sobi-forms' ),
			'replyFrom'                => __( 'From', 'sobi-forms' ),
			'replySubject'             => __( 'Subject', 'sobi-forms' ),
			'replyBody'                => __( 'Message', 'sobi-forms' ),
			'replyAttachments'         => __( 'Attachments', 'sobi-forms' ),
			'replySend'                => __( 'Send', 'sobi-forms' ),
			'replySending'             => __( 'Sending…', 'sobi-forms' ),
			'replyCancel'              => __( 'Cancel', 'sobi-forms' ),
			'replyClose'               => __( 'Close', 'sobi-forms' ),
			'replyMinimize'            => __( 'Minimize', 'sobi-forms' ),
			'replyNoEmail'             => __( 'No email address found in submission.', 'sobi-forms' ),
			'replySelectEmail'         => __( 'Select recipient', 'sobi-forms' ),
			'replyUseTemplate'         => __( 'Use template', 'sobi-forms' ),
			'replyNoTemplates'         => __( 'No templates available.', 'sobi-forms' ),
			'variableTokenHint'        => __( 'Type {{ to insert a variable', 'sobi-forms' ),
			'replyVariableFields'      => __( 'Fields', 'sobi-forms' ),
			'replyVariableSystem'      => __( 'System variables', 'sobi-forms' ),
			'noResults'                => __( 'No results', 'sobi-forms' ),
			'replyVarFormTitle'        => __( 'Form title', 'sobi-forms' ),
			'replyVarFormSlug'         => __( 'Form slug', 'sobi-forms' ),
			'replyVarSubmissionId'     => __( 'Submission ID', 'sobi-forms' ),
			'replyVarSourcePage'       => __( 'Source page', 'sobi-forms' ),
			'toastReplySent'           => __( 'Reply sent.', 'sobi-forms' ),
			'toastReplyError'          => __( 'Could not send reply.', 'sobi-forms' ),
			'timelineReplySent'        => __( 'sent a reply to', 'sobi-forms' ),
			'replyIndicator'           => __( 'Reply sent', 'sobi-forms' ),
			'attachmentIndicator'      => __( 'Has attachment', 'sobi-forms' ),
			'layoutList'               => __( 'List', 'sobi-forms' ),
			'layoutKanban'             => __( 'Kanban', 'sobi-forms' ),
			'kanbanBoard'              => __( 'Kanban board', 'sobi-forms' ),
			'kanbanOther'              => __( 'Other', 'sobi-forms' ),
			/* translators: 1: number of cards shown, 2: total matching submissions */
			'kanbanTruncated'          => __( 'Showing %1$d of %2$d matching submissions', 'sobi-forms' ),
			'kanbanEmptyColumn'        => __( 'No submissions', 'sobi-forms' ),
			'closeDetail'              => __( 'Close detail', 'sobi-forms' ),
			'resizeDetailDrawer'       => __( 'Resize detail drawer', 'sobi-forms' ),
			'export'                   => __( 'Export', 'sobi-forms' ),
			'exportTitle'              => __( 'Export submissions', 'sobi-forms' ),
			'exportClose'              => __( 'Close', 'sobi-forms' ),
			'exportForm'               => __( 'Form', 'sobi-forms' ),
			'exportSelectForm'         => __( 'Select a form', 'sobi-forms' ),
			'exportFormat'             => __( 'Format', 'sobi-forms' ),
			'exportFormatCsv'          => __( 'CSV', 'sobi-forms' ),
			'exportFormatJson'         => __( 'JSON', 'sobi-forms' ),
			'exportView'               => __( 'Submissions', 'sobi-forms' ),
			'exportViewAll'            => __( 'All', 'sobi-forms' ),
			'exportViewUnread'         => __( 'Unread', 'sobi-forms' ),
			'exportViewRead'           => __( 'Read', 'sobi-forms' ),
			'exportViewStarred'        => __( 'Starred', 'sobi-forms' ),
			'exportColumns'            => __( 'Columns', 'sobi-forms' ),
			'exportCustomColumns'      => __( 'Select columns', 'sobi-forms' ),
			'exportCustomColumnsHint'  => __( 'Export all fields by default, or turn on to select specific columns.', 'sobi-forms' ),
			'exportColumnsPlaceholder' => '—',
			'exportColumnsLoading'     => __( 'Loading columns…', 'sobi-forms' ),
			'exportColumnsEmpty'       => __( 'Select at least one column to export.', 'sobi-forms' ),
			'exportColumnsFailed'      => __( 'Could not load columns.', 'sobi-forms' ),
			'exportColumnsGroupMeta'   => __( 'Details', 'sobi-forms' ),
			'exportColumnsGroupFields' => __( 'Form fields', 'sobi-forms' ),
			'exportColumnsNoFields'    => __( 'No form fields', 'sobi-forms' ),
			'exportCountLoading'       => __( 'Counting…', 'sobi-forms' ),
			'exportCountNone'          => __( 'No submissions match these filters.', 'sobi-forms' ),
			'exportCountOne'           => __( '1 submission will be exported.', 'sobi-forms' ),
			/* translators: %d: number of submissions that will be exported */
			'exportCountMany'          => __( '%d submissions will be exported.', 'sobi-forms' ),
			'exportStart'              => __( 'Export', 'sobi-forms' ),
			'exportStarting'           => __( 'Starting…', 'sobi-forms' ),
			'exportStartFailed'        => __( 'Could not start export.', 'sobi-forms' ),
			'exportStatusPending'      => __( 'Pending…', 'sobi-forms' ),
			'exportStatusProcessing'   => __( 'Processing…', 'sobi-forms' ),
			'exportStatusReady'        => __( 'Ready to download', 'sobi-forms' ),
			'exportStatusFailed'       => __( 'Export failed', 'sobi-forms' ),
			'exportDownload'           => __( 'Download', 'sobi-forms' ),
			'exportNew'                => __( 'New export', 'sobi-forms' ),
			'exportTryAgain'           => __( 'Try again', 'sobi-forms' ),
			'exportNetworkError'       => __( 'Request failed — try again.', 'sobi-forms' ),
		);
	}

	/**
	 * @param array $ctx Raw inbox context from Sobiforms_Admin::get_submissions_inbox_context().
	 * @return array
	 */
	public static function serialize_page_state( $ctx ) {
		$list   = self::serialize_list_payload( $ctx );
		$detail = null;

		if ( ! empty( $ctx['selected_id'] ) ) {
			if ( ! empty( $ctx['selected_invalid'] ) || empty( $ctx['selected_row'] ) ) {
				$detail = array(
					'invalid' => true,
				);
			} else {
				$detail = self::serialize_detail( $ctx['selected_row'] );
			}
		}

		$list['detail'] = $detail;

		return $list;
	}

	/**
	 * @param array $ctx Raw inbox context.
	 * @return array
	 */
	public static function serialize_list_payload( $ctx ) {
		$forms_map = isset( $ctx['forms_map'] ) ? $ctx['forms_map'] : array();
		$rows      = array();
		$tag_map   = array();

		$status_map = array();
		$form_pipeline_ids = array();
		if ( Sobiforms_Submission_Statuses::ui_enabled() ) {
			foreach ( Sobiforms_Submission_Statuses::list_all() as $status ) {
				$status_map[ (int) $status['id'] ] = Sobiforms_Submission_Statuses::serialize_status( $status );
			}
		}

		$reply_map       = array();
		$attachment_map  = array();
		if ( ! empty( $ctx['submissions'] ) ) {
			$submission_ids = array_map(
				static function ( $row ) {
					return (int) ( $row['id'] ?? 0 );
				},
				$ctx['submissions']
			);

			if ( Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
				$tag_map = Sobiforms_Submission_Tags::map_for_submissions( $submission_ids );
			}

			if ( Sobiforms_Inbox_Pro_Settings::replies_enabled() ) {
				$reply_map = Sobiforms_Submission_Timeline::map_submissions_with_event_type(
					$submission_ids,
					Sobiforms_Submission_Timeline::EVENT_REPLY_SENT
				);
			}

			if ( Sobiforms_Form_Repository::any_form_has_file_fields() ) {
				$attachment_map = Sobiforms_Submission_Store::map_ids_with_attachments( $submission_ids );
			}
		}

		foreach ( $ctx['submissions'] as $row ) {
			$row_id   = (int) ( $row['id'] ?? 0 );
			$row_tags = isset( $tag_map[ $row_id ] ) ? $tag_map[ $row_id ] : array();
			$rows[]   = self::serialize_list_row(
				$row,
				$forms_map,
				$row_tags,
				$status_map,
				$form_pipeline_ids,
				! empty( $reply_map[ $row_id ] ),
				! empty( $attachment_map[ $row_id ] )
			);
		}

		$forms = array();
		foreach ( $ctx['forms'] as $form ) {
			$forms[] = array(
				'id'    => (int) $form['id'],
				'title' => (string) $form['title'],
			);
		}

		return array(
			'filterArgs'        => $ctx['filter_args'],
			'activeView'        => $ctx['active_view'],
			'filtersActive'     => (bool) $ctx['filters_active'],
			'selectedId'        => (int) $ctx['selected_id'],
			'submissions'       => $rows,
			'counts'            => array(
				'all'     => (int) $ctx['count_all'],
				'unread'  => (int) $ctx['count_unread'],
				'read'    => (int) $ctx['count_read'],
				'starred' => (int) $ctx['count_starred'],
				'spam'    => (int) $ctx['count_spam'],
				'trashed' => (int) ( $ctx['count_trashed'] ?? 0 ),
			),
			'itemsTotal'        => (int) $ctx['items_total'],
			'paged'             => (int) $ctx['paged'],
			'totalPages'        => (int) $ctx['total_pages'],
			'listRangeStart'    => (int) $ctx['list_range_start'],
			'listRangeEnd'      => (int) $ctx['list_range_end'],
			'totalSubmissions'  => (int) $ctx['total_submissions'],
			'forms'             => $forms,
			'filterTags'        => self::serialize_inbox_filter_tags( $ctx ),
			'statuses'          => self::serialize_status_catalog(),
			'statusPipeline'    => self::serialize_status_pipeline( isset( $ctx['filter_form_id'] ) ? (int) $ctx['filter_form_id'] : 0 ),
		);
	}

	/**
	 * Tags with at least one assigned submission for inbox filter chips.
	 *
	 * @param array<string, mixed> $ctx Inbox context.
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_inbox_filter_tags( $ctx ) {
		if ( ! Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
			return array();
		}

		$form_id = isset( $ctx['filter_form_id'] ) ? absint( $ctx['filter_form_id'] ) : 0;
		$tag_id  = isset( $ctx['tag_id'] ) ? absint( $ctx['tag_id'] ) : 0;

		return Sobiforms_Submission_Tags::serialize_tags(
			Sobiforms_Submission_Tags::list_for_inbox_filter_chips( $form_id, $tag_id )
		);
	}

	/**
	 * @param array $row               Submission list row.
	 * @param array $forms_map         Form id => title.
	 * @param array $tags              Assigned tags for the row.
	 * @param array $status_map        Status id => serialized status.
	 * @param array $form_pipeline_ids Form id => status id[] cache (passed by ref).
	 * @param bool  $has_reply         Whether a reply was sent for this submission.
	 * @param bool  $has_attachment    Whether the submission includes a file upload.
	 * @return array
	 */
	public static function serialize_list_row( $row, $forms_map, $tags = array(), $status_map = array(), &$form_pipeline_ids = null, $has_reply = false, $has_attachment = false ) {
		$form_id    = (int) ( $row['form_id'] ?? 0 );
		$form_title = isset( $forms_map[ $form_id ] ) ? $forms_map[ $form_id ] : '—';
		$is_spam    = Sobiforms_Submission_Store::is_spam( $row );

		$payload = array(
			'id'            => (int) $row['id'],
			'formId'        => $form_id,
			'formTitle'     => $form_title,
			'title'         => Sobiforms_Admin::inbox_row_title( $row ),
			'dateDisplay'   => Sobiforms_Admin::inbox_relative_date( $row['created_at'] ?? '' ),
			'dateIso'       => ! empty( $row['created_at'] ) ? mysql2date( 'c', $row['created_at'] ) : '',
			'isRead'        => ! empty( $row['is_read'] ),
			'isStarred'     => ! empty( $row['is_starred'] ),
			'isSpam'        => $is_spam,
			'isTrashed'     => Sobiforms_Submission_Store::is_trashed( $row ),
			'hasReply'      => (bool) $has_reply,
			'hasAttachment' => (bool) $has_attachment,
		);

		if ( Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
			$payload['tags'] = Sobiforms_Submission_Tags::serialize_tags( is_array( $tags ) ? $tags : array() );
		}

		if ( Sobiforms_Submission_Statuses::ui_enabled() ) {
			$status_id         = absint( $row['status_id'] ?? 0 );
			$payload['status'] = isset( $status_map[ $status_id ] ) ? $status_map[ $status_id ] : null;

			if ( is_array( $form_pipeline_ids ) ) {
				if ( ! isset( $form_pipeline_ids[ $form_id ] ) ) {
					$ids = array();
					foreach ( Sobiforms_Submission_Statuses::pipeline_for_form( $form_id ) as $status ) {
						$ids[] = (int) $status['id'];
					}
					$form_pipeline_ids[ $form_id ] = $ids;
				}
				$payload['allowedStatusIds'] = $form_pipeline_ids[ $form_id ];
			}
		}

		return $payload;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_status_catalog() {
		if ( ! Sobiforms_Submission_Statuses::ui_enabled() ) {
			return array();
		}

		return Sobiforms_Submission_Statuses::serialize_statuses( Sobiforms_Submission_Statuses::list_all() );
	}

	/**
	 * @param int $form_id Form scope (0 = full catalog).
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_status_pipeline( $form_id ) {
		if ( ! Sobiforms_Submission_Statuses::ui_enabled() ) {
			return array();
		}

		return Sobiforms_Submission_Statuses::serialize_statuses(
			Sobiforms_Submission_Statuses::pipeline_for_form( $form_id )
		);
	}

	/**
	 * @param array $row Full submission row from get_by_id().
	 * @return array
	 */
	public static function serialize_detail( $row ) {
		$id           = (int) $row['id'];
		$form         = Sobiforms_Form_Repository::get_by_id( $row['form_id'] );
		$form_title   = $form ? $form['title'] : '—';
		$form_edit    = $form
			? admin_url( 'admin.php?page=sobiforms-forms&action=edit&sobiforms_form_id=' . (int) $form['id'] )
			: '';
		$admin_note   = isset( $row['admin_note'] ) ? (string) $row['admin_note'] : '';
		$date_display = Sobiforms_Admin::format_locale_datetime( $row['created_at'] ?? '' );

		$fields = array();
		$form_fields_by_id = array();
		if ( $form && ! empty( $form['fields'] ) && is_array( $form['fields'] ) ) {
			foreach ( $form['fields'] as $form_field ) {
				if ( is_array( $form_field ) && ! empty( $form_field['id'] ) ) {
					$form_fields_by_id[ (string) $form_field['id'] ] = $form_field;
				}
			}
		}

		if ( ! empty( $row['values'] ) && is_array( $row['values'] ) ) {
			foreach ( $row['values'] as $field_id => $item ) {
				$type         = $item['type'] ?? 'text';
				$display      = Sobiforms_Submission_Store::format_field_display( $item );
				$list_values  = Sobiforms_Submission_Store::format_field_display_list( $item );
				$download_url = '';
				$form_field   = isset( $form_fields_by_id[ (string) $field_id ] )
					? $form_fields_by_id[ (string) $field_id ]
					: null;

				if ( 'file' === $type && ! empty( $item['relative_path'] ) ) {
					$download_url = Sobiforms_File_Upload::admin_download_url( $id, (string) $field_id );
				}

				$field_payload = array(
					'id'          => (string) $field_id,
					'label'       => Sobiforms_Form_Repository::strip_linked_text_plain( (string) ( $item['label'] ?? '' ) ),
					'type'        => (string) $type,
					'display'     => (string) $display,
					'listValues'  => $list_values,
					'downloadUrl' => $download_url,
				);

				if ( 'checkbox' === $type ) {
					$field_payload['checkboxOptions'] = Sobiforms_Submission_Store::format_checkbox_inbox_options(
						$item,
						$form_field
					);
				}

				$fields[] = $field_payload;
			}
		}

		$source_title = trim( (string) ( $row['source_title'] ?? '' ) );
		$source_path  = trim( (string) ( $row['source_path'] ?? '' ) );

		$payload = array(
			'id'               => $id,
			'invalid'          => false,
			'title'            => Sobiforms_Admin::inbox_row_title( $row ),
			'createdAt'        => (string) $row['created_at'],
			'createdAtDisplay' => $date_display,
			'isRead'           => ! empty( $row['is_read'] ),
			'isStarred'        => ! empty( $row['is_starred'] ),
			'isSpam'           => Sobiforms_Submission_Store::is_spam( $row ),
			'isTrashed'        => Sobiforms_Submission_Store::is_trashed( $row ),
			'form'             => array(
				'id'      => $form ? (int) $form['id'] : 0,
				'title'   => $form_title,
				'editUrl' => $form_edit,
			),
			'source'           => array(
				'title'     => $source_title,
				'path'      => $source_path,
				'hasSource' => Sobiforms_Admin::inbox_has_source( $row ),
			),
			'adminNote'        => $admin_note,
			'maxNoteLength'    => Sobiforms_Submission_Store::MAX_NOTE_LENGTH,
			'timeline'         => self::serialize_timeline_events( $id ),
			'fields'           => $fields,
		);

		if ( Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
			$payload['tags'] = Sobiforms_Submission_Tags::serialize_tags(
				Sobiforms_Submission_Tags::get_for_submission( $id )
			);
		}

		if ( Sobiforms_Submission_Statuses::ui_enabled() ) {
			$status = Sobiforms_Submission_Statuses::get_by_id( absint( $row['status_id'] ?? 0 ) );
			$payload['status']         = $status ? Sobiforms_Submission_Statuses::serialize_status( $status ) : null;
			$payload['statusPipeline'] = self::serialize_status_pipeline( (int) ( $row['form_id'] ?? 0 ) );
		}

		// Reply feature data.
		$payload['repliesEnabled'] = Sobiforms_Inbox_Pro_Settings::replies_enabled();
		if ( $payload['repliesEnabled'] ) {
			$values  = is_array( $row['values'] ?? null ) ? $row['values'] : array();
			$form_id = (int) ( $row['form_id'] ?? 0 );
			$payload['mailableEmails']  = self::get_mailable_emails_from_values( $values );
			$payload['attachableFiles'] = self::get_attachable_files_from_values( $values, $form_id, $id );
		}

		return $payload;
	}

	/**
	 * Collect mailable email addresses from submission values.
	 *
	 * @param array<string, mixed> $values Submission values.
	 * @return string[]
	 */
	private static function get_mailable_emails_from_values( $values ) {
		if ( ! is_array( $values ) ) {
			return array();
		}

		$emails = array();
		foreach ( $values as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( 'email' !== ( $item['type'] ?? '' ) ) {
				continue;
			}

			$value = isset( $item['value'] ) ? (string) $item['value'] : '';
			if ( is_email( $value ) ) {
				$emails[] = sanitize_email( $value );
			}
		}

		return array_values( array_unique( $emails ) );
	}

	/**
	 * Collect attachable files from submission values.
	 *
	 * @param array<string, mixed> $values        Submission values.
	 * @param int                  $form_id       Form ID.
	 * @param int                  $submission_id Submission ID.
	 * @return array<int, array{relativePath: string, originalName: string}>
	 */
	private static function get_attachable_files_from_values( $values, $form_id, $submission_id ) {
		if ( ! is_array( $values ) ) {
			return array();
		}

		$files = array();
		foreach ( $values as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( 'file' !== ( $item['type'] ?? '' ) ) {
				continue;
			}

			$relative_path = (string) ( $item['relative_path'] ?? '' );
			if ( '' === $relative_path ) {
				continue;
			}

			if ( ! Sobiforms_File_Upload::relative_path_matches_submission( $relative_path, $form_id, $submission_id ) ) {
				continue;
			}

			$absolute = Sobiforms_File_Upload::resolve_absolute_path( $relative_path );
			if ( ! $absolute || ! file_exists( $absolute ) ) {
				continue;
			}

			$files[] = array(
				'relativePath'  => $relative_path,
				'originalName'  => sanitize_file_name( (string) ( $item['original_name'] ?? '' ) ),
			);
		}

		return $files;
	}

	/**
	 * Global tag catalog for inbox bootstrap.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_tag_catalog() {
		if ( ! Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
			return array();
		}

		return Sobiforms_Submission_Tags::serialize_tags( Sobiforms_Submission_Tags::list_all() );
	}

	/**
	 * Serialize timeline rows for the inbox detail panel.
	 *
	 * @param int $submission_id Submission ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_timeline_events( $submission_id ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return array();
		}

		$events = array();
		$hide_activity_events = ! Sobiforms_Inbox_Pro_Settings::activity_enabled();

		foreach ( Sobiforms_Submission_Timeline::list_by_submission( $submission_id ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$event_type = (string) ( $row['event_type'] ?? '' );
			if (
				$hide_activity_events
				&& in_array(
					$event_type,
					array(
						Sobiforms_Submission_Timeline::EVENT_TAG,
						Sobiforms_Submission_Timeline::EVENT_STATUS,
						Sobiforms_Submission_Timeline::EVENT_REPLY_SENT,
					),
					true
				)
			) {
				continue;
			}

			$events[] = self::serialize_timeline_event( $row );
		}

		return $events;
	}

	/**
	 * @param array<string, mixed> $row Timeline table row.
	 * @return array<string, mixed>
	 */
	private static function serialize_timeline_event( $row ) {
		$user_id     = absint( $row['user_id'] ?? 0 );
		$event_type  = sanitize_key( (string) ( $row['event_type'] ?? '' ) );
		$payload_raw = (string) ( $row['payload'] ?? '' );
		$created_at  = (string) ( $row['created_at'] ?? '' );

		$raw_payload = json_decode( $payload_raw, true );
		if ( ! is_array( $raw_payload ) ) {
			$raw_payload = array();
		}

		// Author meta is stored in payload for portal viewers (user_id = 0).
		$author_meta = array();
		if ( ! empty( $raw_payload['authorEmail'] ) && is_string( $raw_payload['authorEmail'] ) ) {
			$author_meta['authorEmail'] = sanitize_email( $raw_payload['authorEmail'] );
		}
		if ( ! empty( $raw_payload['authorName'] ) && is_string( $raw_payload['authorName'] ) ) {
			$author_meta['authorName'] = sanitize_text_field( $raw_payload['authorName'] );
		}

		if ( Sobiforms_Submission_Timeline::EVENT_NOTE === $event_type ) {
			$payload = array(
				'body' => Sobiforms_Submission_Timeline::decode_note_body( $payload_raw ),
			);
		} elseif ( Sobiforms_Submission_Timeline::EVENT_STATUS === $event_type ) {
			$payload = array(
				'fromStatusId' => absint( $raw_payload['from_status_id'] ?? 0 ),
				'toStatusId'   => absint( $raw_payload['to_status_id'] ?? 0 ),
				'fromLabel'    => sanitize_text_field( (string) ( $raw_payload['from_label'] ?? '' ) ),
				'toLabel'      => sanitize_text_field( (string) ( $raw_payload['to_label'] ?? '' ) ),
				'fromColor'    => Sobiforms_Submission_Tags::sanitize_color( (string) ( $raw_payload['from_color'] ?? '' ) ),
				'toColor'      => Sobiforms_Submission_Tags::sanitize_color( (string) ( $raw_payload['to_color'] ?? '' ) ),
			);
		} elseif ( Sobiforms_Submission_Timeline::EVENT_TAG === $event_type ) {
			$payload = array(
				'action'   => sanitize_key( (string) ( $raw_payload['action'] ?? '' ) ),
				'tagId'    => absint( $raw_payload['tag_id'] ?? 0 ),
				'tagName'  => sanitize_text_field( (string) ( $raw_payload['tag_name'] ?? '' ) ),
				'tagColor' => Sobiforms_Submission_Tags::sanitize_color( (string) ( $raw_payload['tag_color'] ?? '' ) ),
			);
		} elseif ( Sobiforms_Submission_Timeline::EVENT_REPLY_SENT === $event_type ) {
			$mail_log_id = absint( $raw_payload['mail_log_id'] ?? 0 );
			$body        = isset( $raw_payload['body'] )
				? Sobiforms_Submission_Timeline::sanitize_reply_body_for_timeline( (string) $raw_payload['body'] )
				: '';

			// Older events only stored mail_log_id — hydrate while the log still exists (30-day retention).
			if ( '' === $body && $mail_log_id && class_exists( 'Sobiforms_Mail_Log', false ) ) {
				$log = Sobiforms_Mail_Log::get_for_retry( $mail_log_id );
				if ( is_array( $log ) && ! empty( $log['body'] ) ) {
					$body = Sobiforms_Submission_Timeline::sanitize_reply_body_for_timeline( (string) $log['body'] );
				}
			}

			$payload = array(
				'to'        => sanitize_email( (string) ( $raw_payload['to'] ?? '' ) ),
				'subject'   => sanitize_text_field( (string) ( $raw_payload['subject'] ?? '' ) ),
				'mailLogId' => $mail_log_id,
				'body'      => $body,
			);
		} else {
			$payload = $raw_payload;
		}

		return array(
			'id'                => (int) ( $row['id'] ?? 0 ),
			'type'              => $event_type,
			'createdAt'         => $created_at,
			'createdAtIso'      => $created_at ? mysql2date( 'c', $created_at ) : '',
			'createdAtDisplay'  => $created_at
				? Sobiforms_Admin::format_locale_datetime( $created_at )
				: '',
			'createdAtRelative' => $created_at ? Sobiforms_Admin::inbox_relative_date( $created_at ) : '',
			'author'            => array(
				'id'   => $user_id,
				'name' => self::timeline_author_name( $user_id, $author_meta ),
			),
			'payload'           => $payload,
		);
	}

	/**
	 * @param int                  $user_id WordPress user ID (0 = system/portal).
	 * @param array<string, mixed> $payload Event payload (may include authorEmail).
	 * @return string
	 */
	private static function timeline_author_name( $user_id, $payload = array() ) {
		if ( $user_id <= 0 ) {
			if ( ! empty( $payload['authorName'] ) && is_string( $payload['authorName'] ) ) {
				return $payload['authorName'];
			}
			if ( ! empty( $payload['authorEmail'] ) && is_string( $payload['authorEmail'] ) ) {
				return $payload['authorEmail'];
			}
			return __( 'System', 'sobi-forms' );
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return __( 'Unknown user', 'sobi-forms' );
		}

		return $user->display_name ? (string) $user->display_name : (string) $user->user_login;
	}

	/**
	 * @return void
	 */
	public static function ajax_list() {
		self::verify_request();

		$filter_args = self::filter_args_from_post();
		$selected_id = self::post_int( 'selected_id' );
		$ctx         = Sobiforms_Admin::get_submissions_inbox_context( $filter_args, $selected_id );

		self::send_success( self::serialize_list_payload( $ctx ) );
	}

	/**
	 * @return void
	 */
	public static function ajax_detail() {
		$id = self::post_int( 'submission_id' );
		list( , $row ) = self::verify_submission_request( $id );

		self::send_success( self::serialize_detail( $row ) );
	}

	/**
	 * @return void
	 */
	public static function ajax_mark_read() {
		$id = self::post_int( 'submission_id' );
		self::verify_submission_request( $id );
		$ok = $id ? Sobiforms_Submission_Store::mark_read( $id ) : false;

		if ( ! $ok ) {
			self::send_error( 'mark_read_error', __( 'Could not mark submission as read.', 'sobi-forms' ) );
		}

		self::send_success(
			array(
				'flash' => 'marked_read',
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_mark_unread() {
		$id = self::post_int( 'submission_id' );
		self::verify_submission_request( $id );
		$ok = $id ? Sobiforms_Submission_Store::mark_unread( $id ) : false;

		if ( ! $ok ) {
			self::send_error( 'mark_unread_error', __( 'Could not mark submission as unread.', 'sobi-forms' ) );
		}

		self::send_success(
			array(
				'flash' => 'marked_unread',
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_toggle_star() {
		$id = self::post_int( 'submission_id' );
		self::verify_submission_request( $id );
		$new = $id ? Sobiforms_Submission_Store::toggle_starred( $id ) : false;

		if ( false === $new ) {
			self::send_error( 'toggle_star_error', __( 'Could not update star.', 'sobi-forms' ) );
		}

		self::send_success(
			array(
				'isStarred' => (bool) $new,
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_mark_spam() {
		$id = self::post_int( 'submission_id' );
		list( , $row ) = self::verify_submission_request( $id );

		if ( ! $row || Sobiforms_Submission_Store::is_spam( $row ) ) {
			self::send_error( 'mark_spam_error', __( 'Could not mark submission as spam.', 'sobi-forms' ) );
		}

		Sobiforms_Akismet::submit_spam( $row );
		$ok = Sobiforms_Submission_Store::update_spam_status( $id, Sobiforms_Submission_Store::SPAM_SPAM );

		if ( ! $ok ) {
			self::send_error( 'mark_spam_error', __( 'Could not mark submission as spam.', 'sobi-forms' ) );
		}

		self::send_success(
			array(
				'flash' => 'marked_spam',
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_mark_not_spam() {
		$id = self::post_int( 'submission_id' );
		list( , $row ) = self::verify_submission_request( $id );

		if ( ! $row || ! Sobiforms_Submission_Store::is_spam( $row ) ) {
			self::send_error( 'mark_not_spam_error', __( 'Could not mark submission as not spam.', 'sobi-forms' ) );
		}

		Sobiforms_Akismet::submit_ham( $row );
		$ok = Sobiforms_Submission_Store::update_spam_status( $id, Sobiforms_Submission_Store::SPAM_HAM );

		if ( $ok ) {
			Sobiforms_Automations::maybe_dispatch_for_submission( $id );
		} else {
			self::send_error( 'mark_not_spam_error', __( 'Could not mark submission as not spam.', 'sobi-forms' ) );
		}

		self::send_success(
			array(
				'flash' => 'marked_not_spam',
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_save_note() {
		self::verify_inbox_request();

		if ( sobiforms_has_feature( 'advanced_inbox' ) ) {
			self::send_error(
				'note_append_required',
				__( 'Use Add note in the Notes section to append a new note.', 'sobi-forms' )
			);
		}

		$id = self::post_int( 'submission_id' );
		self::verify_submission_request( $id );
		$note = self::get_post_admin_note();
		$ok   = $id ? Sobiforms_Submission_Store::update_note( $id, $note ) : false;

		if ( ! $ok ) {
			self::send_error( 'note_error', __( 'Could not save note.', 'sobi-forms' ) );
		}

		$row = Sobiforms_Submission_Store::get_by_id( $id );
		$stored_note = $row ? (string) ( $row['admin_note'] ?? '' ) : $note;

		self::send_success(
			array(
				'flash'     => 'note_saved',
				'adminNote' => $stored_note,
				'detail'    => $row ? self::serialize_detail( $row ) : null,
			)
		);
	}

	/**
	 * @return void
	 */
	public static function ajax_delete() {
		$id = self::post_int( 'submission_id' );
		self::verify_submission_request( $id );

		$filter_args = self::filter_args_from_post();
		$selected_id = self::post_int( 'selected_id' );
		$permanent   = self::post_flag( 'permanent' );
		$detail_id   = $selected_id;

		if ( ! $id ) {
			self::send_error( 'delete_error', __( 'Could not delete submission.', 'sobi-forms' ) );
		}

		if ( $permanent ) {
			$deleted = Sobiforms_Submission_Store::delete( $id );
			if ( ! $deleted ) {
				self::send_error( 'delete_error', __( 'Could not delete submission.', 'sobi-forms' ) );
			}
			if ( $detail_id === $id ) {
				$detail_id = 0;
			}
			self::respond_list_mutation( $filter_args, $detail_id, 'deleted_permanently' );
		}

		$trashed = $id ? Sobiforms_Submission_Store::trash( $id ) : false;
		if ( ! $trashed ) {
			self::send_error( 'delete_error', __( 'Could not delete submission.', 'sobi-forms' ) );
		}

		if ( $detail_id === $id ) {
			$detail_id = 0;
		}

		self::respond_list_mutation( $filter_args, $detail_id, 'trashed' );
	}

	/**
	 * @return void
	 */
	public static function ajax_restore() {
		$actor = self::verify_inbox_request();

		$filter_args = self::filter_args_from_post();
		$selected_id = self::post_int( 'selected_id' );
		$ids         = self::post_submission_ids();
		if ( empty( $ids ) ) {
			$id = self::post_int( 'submission_id' );
			if ( $id ) {
				$ids = array( $id );
			}
		}
		$ids = self::filter_ids_for_actor( $ids, $actor );

		$restored = Sobiforms_Submission_Store::restore_ids( $ids );
		if ( $restored < 1 ) {
			self::send_error( 'restore_error', __( 'Could not restore submission.', 'sobi-forms' ) );
		}

		$detail_id = $selected_id;
		if ( $detail_id && in_array( $detail_id, $ids, true ) ) {
			$detail_id = 0;
		}

		$flash = count( $ids ) > 1 ? 'bulk_restored' : 'restored';
		self::respond_list_mutation( $filter_args, $detail_id, $flash );
	}

	/**
	 * @return void
	 */
	public static function ajax_bulk() {
		$actor = self::verify_inbox_request();

		$action      = self::post_sanitized_key( 'bulk_action' );
		$ids         = self::filter_ids_for_actor( self::post_submission_ids(), $actor );
		$filter_args = self::filter_args_from_post();
		$selected_id = self::post_int( 'selected_id' );

		if ( empty( $ids ) || '' === $action ) {
			self::send_error( 'bulk_error', __( 'Could not complete the bulk action.', 'sobi-forms' ) );
		}

		$flash       = 'bulk_error';
		$detail_id   = $selected_id;
		$state       = Sobiforms_Admin::get_inbox_filter_state( $filter_args );

		switch ( $action ) {
			case 'mark_read':
				foreach ( $ids as $id ) {
					Sobiforms_Submission_Store::mark_read( $id );
				}
				$flash = 'bulk_marked_read';
				break;

			case 'mark_unread':
				foreach ( $ids as $id ) {
					Sobiforms_Submission_Store::mark_unread( $id );
				}
				$flash = 'bulk_marked_unread';
				break;

			case 'star':
				foreach ( $ids as $id ) {
					Sobiforms_Submission_Store::set_starred( $id, true );
				}
				$flash = 'bulk_starred';
				break;

			case 'unstar':
				foreach ( $ids as $id ) {
					Sobiforms_Submission_Store::set_starred( $id, false );
				}
				$flash = 'bulk_unstarred';
				break;

			case 'mark_spam':
				foreach ( $ids as $id ) {
					$row = Sobiforms_Submission_Store::get_by_id( $id );
					if ( $row && ! Sobiforms_Submission_Store::is_spam( $row ) ) {
						Sobiforms_Akismet::submit_spam( $row );
						Sobiforms_Submission_Store::update_spam_status( $id, Sobiforms_Submission_Store::SPAM_SPAM );
					}
				}
				$flash = 'bulk_marked_spam';
				break;

			case 'mark_not_spam':
				foreach ( $ids as $id ) {
					$row = Sobiforms_Submission_Store::get_by_id( $id );
					if ( $row && Sobiforms_Submission_Store::is_spam( $row ) ) {
						Sobiforms_Akismet::submit_ham( $row );
						if ( Sobiforms_Submission_Store::update_spam_status( $id, Sobiforms_Submission_Store::SPAM_HAM ) ) {
							Sobiforms_Automations::maybe_dispatch_for_submission( $id );
						}
					}
				}
				$flash = 'bulk_marked_not_spam';
				break;

			case 'delete':
				if ( $state['trashed_only'] ) {
					$deleted = Sobiforms_Submission_Store::delete_ids( $ids );
					$flash   = $deleted > 0 ? 'bulk_deleted_permanently' : 'bulk_error';
				} else {
					$trashed = Sobiforms_Submission_Store::trash_ids( $ids );
					$flash   = ! empty( $trashed ) ? 'bulk_trashed' : 'bulk_error';
				}
				if ( $detail_id && in_array( $detail_id, $ids, true ) ) {
					$detail_id = 0;
				}
				break;

			case 'delete_permanently':
				$deleted = Sobiforms_Submission_Store::delete_ids( $ids );
				$flash   = $deleted > 0 ? 'bulk_deleted_permanently' : 'bulk_error';
				if ( $detail_id && in_array( $detail_id, $ids, true ) ) {
					$detail_id = 0;
				}
				break;

			case 'restore':
				$restored = Sobiforms_Submission_Store::restore_ids( $ids );
				$flash    = $restored > 0 ? 'bulk_restored' : 'bulk_error';
				if ( $detail_id && in_array( $detail_id, $ids, true ) ) {
					$detail_id = 0;
				}
				break;

			case 'tag_add':
				if ( ! Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
					self::send_error( 'tags_disabled', __( 'Tags are disabled in Inbox Pro settings.', 'sobi-forms' ), 403 );
				}
				$tag_id = self::post_int( 'tag_id' );
				if ( ! $tag_id || ! Sobiforms_Submission_Tags::get_by_id( $tag_id ) ) {
					self::send_error( 'invalid_tag', __( 'Tag not found.', 'sobi-forms' ) );
				}
				$tagged = Sobiforms_Submission_Tags::bulk_apply( $ids, $tag_id );
				$flash  = $tagged > 0 ? 'bulk_tagged' : 'bulk_error';
				break;

			case 'set_status':
				if ( ! Sobiforms_Submission_Statuses::ui_enabled() ) {
					self::send_error( 'pro_required', __( 'Advanced inbox requires an active Pro license.', 'sobi-forms' ), 403 );
				}
				$status_id = self::post_int( 'status_id' );
				if ( ! $status_id || ! Sobiforms_Submission_Statuses::get_by_id( $status_id ) ) {
					self::send_error( 'invalid_status', __( 'Could not update status.', 'sobi-forms' ) );
				}
				$updated = Sobiforms_Submission_Statuses::bulk_set( $ids, $status_id );
				$flash   = $updated > 0 ? 'bulk_status' : 'bulk_error';
				break;

			case 'tag_remove':
				if ( ! Sobiforms_Inbox_Pro_Settings::tags_enabled() ) {
					self::send_error( 'tags_disabled', __( 'Tags are disabled in Inbox Pro settings.', 'sobi-forms' ), 403 );
				}
				$tag_id = self::post_int( 'tag_id' );
				if ( ! $tag_id || ! Sobiforms_Submission_Tags::get_by_id( $tag_id ) ) {
					self::send_error( 'invalid_tag', __( 'Tag not found.', 'sobi-forms' ) );
				}
				$untagged = Sobiforms_Submission_Tags::bulk_remove( $ids, $tag_id );
				$flash    = $untagged > 0 ? 'bulk_untagged' : 'bulk_error';
				break;

			default:
				self::send_error( 'bulk_error', __( 'Could not complete the bulk action.', 'sobi-forms' ) );
		}

		$ctx = Sobiforms_Admin::get_submissions_inbox_context( $filter_args, $detail_id );
		$data = self::serialize_list_payload( $ctx );
		$data['flash'] = $flash;
		$data['selectedId'] = $detail_id;

		if ( $detail_id > 0 ) {
			$row = Sobiforms_Submission_Store::get_by_id( $detail_id );
			$data['detail'] = $row ? self::serialize_detail( $row ) : array( 'invalid' => true );
		} else {
			$data['detail'] = null;
		}

		self::send_success( $data );
	}

	/**
	 * @return void
	 */
	public static function ajax_mark_all_read() {
		self::verify_request();

		$filter_args = self::filter_args_from_post();
		$state       = Sobiforms_Admin::get_inbox_filter_state( $filter_args );

		Sobiforms_Submission_Store::mark_filtered_read(
			$state['form_id'],
			$state['search'],
			$state['unread_only'],
			$state['starred_only'],
			$state['spam_only'],
			$state['read_only'],
			$state['not_starred_only'],
			$state['trashed_only'],
			$state['tag_id'],
			$state['status_filter']
		);

		$selected_id = self::post_int( 'selected_id' );
		$ctx         = Sobiforms_Admin::get_submissions_inbox_context( $filter_args, $selected_id );
		$data        = self::serialize_list_payload( $ctx );
		$data['flash'] = 'marked_all_read';

		self::send_success( $data );
	}

	/**
	 * @return void
	 */
	public static function ajax_purge() {
		self::verify_request();

		$filter_args = self::filter_args_from_post();
		$state       = Sobiforms_Admin::get_inbox_filter_state( $filter_args );
		$detail_id   = 0;

		if ( $state['trashed_only'] ) {
			$deleted = Sobiforms_Submission_Store::purge_filtered(
				$state['form_id'],
				$state['search'],
				$state['unread_only'],
				$state['starred_only'],
				$state['spam_only'],
				$state['read_only'],
				$state['not_starred_only'],
				true,
				$state['tag_id'],
				$state['status_filter']
			);
			$flash = $deleted > 0 ? 'all_deleted_permanently' : 'delete_error';
		} else {
			$trashed = Sobiforms_Submission_Store::trash_filtered(
				$state['form_id'],
				$state['search'],
				$state['unread_only'],
				$state['starred_only'],
				$state['spam_only'],
				$state['read_only'],
				$state['not_starred_only'],
				false,
				$state['tag_id'],
				$state['status_filter']
			);
			$flash = $trashed > 0 ? 'all_trashed' : 'delete_error';
		}

		self::respond_list_mutation( $filter_args, $detail_id, $flash );
	}

	/**
	 * Parse inbox filter args from POST body.
	 *
	 * @return array
	 */
	private static function filter_args_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in verify_request(); values sanitized below.
		$bucket = array();
		foreach ( array( 'sobiforms_form_id', 's', 'unread', 'starred', 'spam', 'read', 'not_starred', 'trashed', 'tag', 'status', 'paged', 'layout' ) as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}

			$raw = wp_unslash( $_POST[ $key ] );
			if ( 'sobiforms_form_id' === $key || 'paged' === $key || 'tag' === $key ) {
				$bucket[ $key ] = absint( $raw );
			} elseif ( 'status' === $key ) {
				$bucket[ $key ] = Sobiforms_Submission_Statuses::parse_filter( $raw );
			} elseif ( 'layout' === $key ) {
				$bucket[ $key ] = sanitize_key( (string) $raw );
			} elseif ( 's' === $key ) {
				$bucket[ $key ] = sanitize_text_field( $raw );
			} else {
				$bucket[ $key ] = sanitize_text_field( $raw );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		return Sobiforms_Admin::parse_inbox_filter_args( $bucket );
	}

	/**
	 * Read a positive integer from the verified AJAX POST body.
	 *
	 * @param string $key     POST key.
	 * @param int    $default Default when missing.
	 * @return int
	 */
	private static function post_int( $key, $default = 0 ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_request().
		if ( ! isset( $_POST[ $key ] ) ) {
			return $default;
		}

		return absint( wp_unslash( $_POST[ $key ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Read a sanitized key from the verified AJAX POST body.
	 *
	 * @param string $key     POST key.
	 * @param string $default Default when missing.
	 * @return string
	 */
	private static function post_sanitized_key( $key, $default = '' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_request().
		if ( ! isset( $_POST[ $key ] ) ) {
			return $default;
		}

		return sanitize_key( wp_unslash( $_POST[ $key ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Read submission IDs from the verified AJAX POST body.
	 *
	 * @return int[]
	 */
	private static function post_submission_ids() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_request().
		if ( ! isset( $_POST['submission_ids'] ) ) {
			return array();
		}

		$ids = array_map( 'absint', (array) wp_unslash( $_POST['submission_ids'] ) );

		return array_values( array_unique( array_filter( $ids ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Read a boolean flag from the verified AJAX POST body.
	 *
	 * @param string $key POST key.
	 * @return bool
	 */
	private static function post_flag( $key ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_request().
		if ( ! isset( $_POST[ $key ] ) ) {
			return false;
		}

		$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return '1' === (string) $value || 'true' === (string) $value;
	}

	/**
	 * @param array<string, mixed> $filter_args Filter args.
	 * @param int                    $selected_id Selected submission ID.
	 * @param string                 $flash       Flash key.
	 * @param array<string, mixed>   $extra       Extra response fields.
	 * @return void
	 */
	private static function respond_list_mutation( $filter_args, $selected_id, $flash, $extra = array() ) {
		$ctx  = Sobiforms_Admin::get_submissions_inbox_context( $filter_args, $selected_id );
		$data = self::serialize_list_payload( $ctx );
		$data['flash']      = $flash;
		$data['selectedId'] = $selected_id;

		if ( $selected_id > 0 ) {
			$row = Sobiforms_Submission_Store::get_by_id( $selected_id );
			$data['detail'] = $row ? self::serialize_detail( $row ) : array( 'invalid' => true );
		} else {
			$data['detail'] = null;
		}

		if ( ! empty( $extra ) ) {
			$data = array_merge( $data, $extra );
		}

		self::send_success( $data );
	}

	/**
	 * @return void
	 */
	/**
	 * Verify inbox AJAX nonce and actor (WP cap or portal session).
	 *
	 * @return Sobiforms_Portal_Actor
	 */
	public static function verify_inbox_request() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$actor = Sobiforms_Inbox_Actor::current();
		if ( ! $actor ) {
			self::send_error( 'forbidden', __( 'You do not have permission to perform this action.', 'sobi-forms' ), 403 );
		}

		return $actor;
	}

	/**
	 * Verify request and that the actor may access the submission.
	 *
	 * @param int $submission_id Submission ID.
	 * @return array{0: Sobiforms_Portal_Actor, 1: array<string, mixed>}
	 */
	public static function verify_submission_request( $submission_id ) {
		$actor = self::verify_inbox_request();
		$row   = Sobiforms_Inbox_Actor::require_submission_access( $submission_id, $actor );
		return array( $actor, $row );
	}

	/**
	 * @return string
	 */
	public static function get_post_admin_note() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_inbox_request().
		if ( ! isset( $_POST['admin_note'] ) ) {
			return '';
		}

		return sanitize_textarea_field( wp_unslash( $_POST['admin_note'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Keep only submission IDs the actor may access.
	 *
	 * @param int[]                       $ids   Submission IDs.
	 * @param Sobiforms_Portal_Actor|null $actor Actor.
	 * @return int[]
	 */
	private static function filter_ids_for_actor( array $ids, $actor = null ) {
		$actor = $actor ? $actor : Sobiforms_Inbox_Actor::current();
		if ( ! $actor ) {
			return array();
		}

		$allowed = array();
		foreach ( $ids as $id ) {
			$id  = absint( $id );
			$row = $id ? Sobiforms_Submission_Store::get_by_id( $id ) : null;
			if ( $row && $actor->can_access_form( (int) $row['form_id'] ) ) {
				$allowed[] = $id;
			}
		}

		return $allowed;
	}

	/**
	 * @return void
	 */
	private static function verify_request() {
		self::verify_inbox_request();
	}

	/**
	 * @param array $data Response data.
	 * @return void
	 */
	private static function send_success( $data ) {
		wp_send_json_success( $data );
	}

	/**
	 * @param string $code    Error code.
	 * @param string $message Human-readable message.
	 * @param int    $status  HTTP status hint (unused by wp_send_json_error).
	 * @return void
	 */
	private static function send_error( $code, $message, $status = 400 ) {
		wp_send_json_error(
			array(
				'code'    => $code,
				'message' => $message,
				'status'  => $status,
			)
		);
	}
}
