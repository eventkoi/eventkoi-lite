<?php
/**
 * What an AI app can do in EventKoi.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

use WP_Error;
use WP_REST_Request;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI_Tools.
 *
 * Every tool goes through the same routes as the admin screens, so the same
 * permission checks, cleaning and side effects apply.
 */
class AI_Tools {

	const MAX_BULK = 50;

	/**
	 * Whether a tool exists and the current user's account may use it. A switch
	 * that is off does not hide it, see refusal().
	 *
	 * @param string $slug Tool name.
	 * @return bool
	 */
	public static function exists( string $slug ): bool {
		$tool = self::catalog()[ $slug ] ?? null;

		return null !== $tool && self::permitted( $tool );
	}

	/**
	 * The tools the current user may use, as an AI app reads them. Apps keep this
	 * list for a whole chat, so tools behind a switch that is off are in it too:
	 * otherwise the user would have to start over after turning the switch on.
	 *
	 * @return array[]
	 */
	public static function listing(): array {
		$list = array();
		foreach ( self::catalog() as $slug => $tool ) {
			if ( ! self::permitted( $tool ) ) {
				continue;
			}

			$readonly = ! in_array( 'write', $tool['needs'], true );
			$schema   = self::schema( $tool );
			if ( empty( $schema['properties'] ) ) {
				$schema['properties'] = new \stdClass();
			}

			$list[] = array(
				'name'        => $slug,
				'title'       => $tool['label'],
				'description' => $tool['description'],
				'inputSchema' => $schema,
				'annotations' => array(
					'title'           => $tool['label'],
					'readOnlyHint'    => $readonly,
					'destructiveHint' => ! empty( $tool['confirm'] ) || ! empty( $tool['destructive'] ),
					'idempotentHint'  => $readonly,
					'openWorldHint'   => false,
				),
			);
		}

		return $list;
	}

	/**
	 * Check the input and run a tool.
	 *
	 * @param string $slug  Tool name.
	 * @param array  $input Input.
	 * @return array|WP_Error
	 */
	public static function call( string $slug, array $input ) {
		$tool = self::catalog()[ $slug ] ?? null;
		if ( null === $tool ) {
			return new WP_Error( 'eventkoi_no_tool', 'There is no such tool.' );
		}

		$valid = rest_validate_value_from_schema( $input, self::schema( $tool ), 'input' );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		// Some apps send "false" as text, which would count as true.
		$input = rest_sanitize_value_from_schema( $input, self::schema( $tool ), 'input' );
		if ( is_wp_error( $input ) ) {
			return $input;
		}

		return self::run( $slug, $tool, $input );
	}

	/**
	 * Whether the current user's account may use a tool.
	 *
	 * @param array $tool Tool definition.
	 * @return bool
	 */
	private static function permitted( array $tool ): bool {
		foreach ( (array) $tool['caps'] as $cap ) {
			if ( Permissions::user_can( $cap ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Why a tool cannot run right now, if it cannot.
	 *
	 * @param array $tool Tool definition.
	 * @return WP_Error|null
	 */
	private static function refusal( array $tool ): ?WP_Error {
		if ( ! AI_Access::is_enabled() || ! self::permitted( $tool ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to do this.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		$off = array();
		foreach ( $tool['needs'] as $need ) {
			if ( ! AI_Access::allows( array( $need ) ) ) {
				$off[] = '"' . AI_Access::label( $need ) . '"';
			}
		}

		return $off ? new WP_Error(
			'eventkoi_switched_off',
			sprintf( 'Switched off by the site owner. Tell the user to turn on %1$s under %2$s. After that this works right away, in the same chat.', implode( ' and ', $off ), AI_Access::WHERE ),
			array( 'status' => 403 )
		) : null;
	}

	/**
	 * Run a tool. Tools that cannot be undone first answer with a summary and
	 * a code, and only act when the same request comes back with that code.
	 *
	 * @param string $slug  Tool name.
	 * @param array  $tool  Tool definition.
	 * @param array  $input Input.
	 * @return array|WP_Error
	 */
	private static function run( string $slug, array $tool, array $input ) {
		$refusal = self::refusal( $tool );
		if ( null !== $refusal ) {
			return $refusal;
		}

		$code = (string) ( $input['confirm_code'] ?? '' );
		unset( $input['confirm_code'] );

		$summary = null;
		if ( ! empty( $tool['confirm'] ) ) {
			$summary = call_user_func( array( AI_Actions::class, $tool['confirm'] ), $input );
			if ( is_wp_error( $summary ) ) {
				return $summary;
			}
		}

		// Null means this request has nothing to confirm.
		if ( null !== $summary ) {
			// The code only fits this person, this tool, this input and what it would do right now.
			$key    = 'eventkoi_ai_' . md5( wp_json_encode( array( get_current_user_id(), $slug, $input, $summary ) ) );
			$stored = get_transient( $key );

			if ( '' === $code || ! is_string( $stored ) || ! hash_equals( $stored, $code ) ) {
				$stored = wp_generate_password( 12, false );
				set_transient( $key, $stored, 10 * MINUTE_IN_SECONDS );

				return array(
					'status'       => 'needs_confirmation',
					'summary'      => $summary,
					'confirm_code' => $stored,
					'next_step'    => 'Nothing has happened yet. Show this summary to the user. Only if they agree, call this tool again with the same input plus this confirm_code within 10 minutes.',
				);
			}

			delete_transient( $key );
		}

		return call_user_func( array( AI_Actions::class, $tool['run'] ), $input );
	}

	/**
	 * Full input schema of a tool.
	 *
	 * @param array $tool Tool definition.
	 * @return array
	 */
	private static function schema( array $tool ): array {
		$properties = $tool['input'] ?? array();
		if ( ! empty( $tool['confirm'] ) ) {
			$properties['confirm_code'] = self::text( 'Leave out on the first call. Send the code from the first answer once the user has agreed.' );
		}

		$schema = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
		if ( ! empty( $tool['required'] ) ) {
			$schema['required'] = $tool['required'];
		}

		return $schema;
	}

	/**
	 * Text input.
	 *
	 * @param string   $description What it is.
	 * @param string[] $options     Allowed values.
	 * @return array
	 */
	private static function text( string $description, array $options = array() ): array {
		$field = array(
			'type'        => 'string',
			'description' => $description,
		);
		if ( $options ) {
			$field['enum'] = $options;
		}

		return $field;
	}

	/**
	 * Whole number input.
	 *
	 * @param string $description What it is.
	 * @param int    $minimum     Lowest value.
	 * @return array
	 */
	private static function number( string $description, int $minimum = 1 ): array {
		return array(
			'type'        => 'integer',
			'minimum'     => $minimum,
			'description' => $description,
		);
	}

	/**
	 * Yes or no input.
	 *
	 * @param string $description What it is.
	 * @return array
	 */
	private static function flag( string $description ): array {
		return array(
			'type'        => 'boolean',
			'description' => $description,
		);
	}

	/**
	 * List of IDs.
	 *
	 * @param string $description What they are.
	 * @return array
	 */
	private static function ids( string $description ): array {
		return array(
			'type'        => 'array',
			'items'       => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'minItems'    => 1,
			'maxItems'    => self::MAX_BULK,
			'description' => $description,
		);
	}

	/**
	 * Object input.
	 *
	 * @param string $description What it is.
	 * @param array  $properties  Its fields. Empty accepts any.
	 * @param array  $required    Required fields.
	 * @return array
	 */
	private static function fields( string $description, array $properties = array(), array $required = array() ): array {
		$field = array(
			'type'                 => 'object',
			'description'          => $description,
			'additionalProperties' => empty( $properties ),
		);
		if ( $properties ) {
			$field['properties'] = $properties;
		}
		if ( $required ) {
			$field['required'] = $required;
		}

		return $field;
	}

	/**
	 * List of objects.
	 *
	 * @param string $description What they are.
	 * @param array  $item        One entry.
	 * @param int    $maximum     Most entries.
	 * @return array
	 */
	private static function rows( string $description, array $item, int $maximum = 200 ): array {
		return array(
			'type'        => 'array',
			'items'       => $item,
			'maxItems'    => $maximum,
			'description' => $description,
		);
	}

	/**
	 * Every tool. Descriptions are read by the AI app, not by people, so they
	 * stay in English.
	 *
	 * @return array<string,array>
	 */
	private static function catalog(): array {
		$event = self::event_input();
		$tools = array(
			'site-overview'       => array(
				'label'       => 'Site overview',
				'description' => 'Start here. Site time zone, the time now, currency, calendars, how many events there are, and what you are allowed to do.',
				'needs'       => array(),
				'caps'        => Permissions::cap_keys(),
				'run'         => 'site_overview',
			),
			'list-events'         => array(
				'label'       => 'List events',
				'description' => 'Find events by name, time, calendar or status. Use list-event-dates for what is on between two days.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'run'         => 'list_events',
				'input'       => array(
					'search'       => self::text( 'Words in the title.' ),
					'when'         => self::text( 'Where the event is in time.', array( 'upcoming', 'live', 'past', 'tbc' ) ),
					'status'       => self::text( 'Publishing status. Left out means all except trash.', array( 'publish', 'draft', 'pending', 'future', 'trash' ) ),
					'from'         => self::text( 'Starting on or after, YYYY-MM-DD.' ),
					'to'           => self::text( 'Starting on or before, YYYY-MM-DD.' ),
					'calendar_ids' => self::ids( 'Only these calendars.' ),
					'page'         => self::number( 'Page, from 1.' ),
					'per_page'     => array( 'maximum' => 50 ) + self::number( 'Events per page, up to 50. Default 20.' ),
				),
			),
			'get-event'           => array(
				'label'       => 'Get event',
				'description' => 'Everything about one event: dates, locations, RSVP and ticket settings.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'run'         => 'get_event',
				'input'       => array( 'event_id' => self::number( 'Event ID.' ) ),
				'required'    => array( 'event_id' ),
			),
			'list-event-dates'    => array(
				'label'       => 'List dates',
				'description' => 'Single dates on the calendar between two days. Published events only, unless you ask for one event by its ID.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'run'         => 'list_event_dates',
				'input'       => array(
					'from'         => self::text( 'First day, YYYY-MM-DD.' ),
					'to'           => self::text( 'Last day, YYYY-MM-DD. At most 366 days later.' ),
					'calendar_ids' => self::ids( 'Only these calendars.' ),
					'event_id'     => self::number( 'Only this event.' ),
				),
				'required'    => array( 'from', 'to' ),
			),
			'list-calendars'      => array(
				'label'       => 'List calendars',
				'description' => 'All calendars with their ID, colour, shortcode and settings.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_calendars_edit', 'eventkoi_calendars_add', 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'run'         => 'list_calendars',
			),
			'list-tickets'        => array(
				'label'       => 'List tickets',
				'description' => 'Ticket types of an event with price, how many are available and sold, and when they are on sale.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'run'         => 'list_tickets',
				'input'       => array( 'event_id' => self::number( 'Event ID.' ) ),
				'required'    => array( 'event_id' ),
			),
			'sales-report'        => array(
				'label'       => 'Sales report',
				'description' => 'Orders, tickets sold, earnings and refunds for the whole site or one event. Has no customer details.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_orders_view' ),
				'run'         => 'sales_report',
				'input'       => array(
					'event_id' => self::number( 'Only this event.' ),
					'from'     => self::text( 'First day, YYYY-MM-DD.' ),
					'to'       => self::text( 'Last day, YYYY-MM-DD.' ),
				),
			),
			'get-settings'        => array(
				'label'       => 'Get settings',
				'description' => 'EventKoi settings. Keys, passwords and license details are never included.',
				'needs'       => array(),
				'caps'        => array( 'eventkoi_settings_defaults' ),
				'run'         => 'get_settings',
			),
			'create-event'        => array(
				'label'       => 'Create event',
				'description' => 'Create an event. It is a draft unless status is publish.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_add' ),
				'run'         => 'create_event',
				'input'       => $event,
				'required'    => array( 'title' ),
			),
			'update-event'        => array(
				'label'       => 'Update event',
				'description' => 'Change an event. Send only what should change; everything else is kept. Lists that are sent (dates, locations) replace the whole list.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'run'         => 'update_event',
				'input'       => array( 'event_id' => self::number( 'Event ID.' ) ) + $event,
				'required'    => array( 'event_id' ),
				'destructive' => true,
			),
			'duplicate-event'     => array(
				'label'       => 'Duplicate event',
				'description' => 'Copy an event. Answers with the new event.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_add' ),
				'run'         => 'duplicate_event',
				'input'       => array( 'event_id' => self::number( 'Event to copy.' ) ),
				'required'    => array( 'event_id' ),
			),
			'trash-events'        => array(
				'label'       => 'Move events to trash',
				'description' => 'Move events to the trash. They can be restored with restore-events.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'run'         => 'trash_events',
				'input'       => array( 'event_ids' => self::ids( 'Events to move.' ) ),
				'required'    => array( 'event_ids' ),
				'destructive' => true,
			),
			'restore-events'      => array(
				'label'       => 'Restore events',
				'description' => 'Bring events back from the trash.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'run'         => 'restore_events',
				'input'       => array( 'event_ids' => self::ids( 'Events to restore.' ) ),
				'required'    => array( 'event_ids' ),
			),
			'set-event-image'     => array(
				'label'       => 'Set event image',
				'description' => 'Use a picture from the web or the media library as the event image.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'run'         => 'set_event_image',
				'input'       => array(
					'event_id'      => self::number( 'Event ID.' ),
					'image_url'     => self::text( 'Web address of a JPG, PNG, GIF or WebP picture. It is copied into the media library.' ),
					'attachment_id' => self::number( 'Picture that is already in the media library.' ),
				),
				'required'    => array( 'event_id' ),
			),
			'update-calendar'     => array(
				'label'       => 'Update calendar',
				'description' => 'Change a calendar. Send only what should change.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_calendars_edit' ),
				'run'         => 'update_calendar',
				'input'       => array( 'calendar_id' => self::number( 'Calendar ID.' ) ) + self::calendar_input(),
				'required'    => array( 'calendar_id' ),
				'destructive' => true,
			),
			'create-ticket'       => array(
				'label'       => 'Create ticket',
				'description' => 'Add a ticket type to an event. The event sells tickets once its attendance is tickets (see update-event).',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'run'         => 'create_ticket',
				'input'       => array( 'event_id' => self::number( 'Event ID.' ) ) + self::ticket_input(),
				'required'    => array( 'event_id', 'name', 'price' ),
			),
			'update-ticket'       => array(
				'label'       => 'Update ticket',
				'description' => 'Change a ticket type. Send only what should change. People who already bought keep the price they paid.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'run'         => 'update_ticket',
				'input'       => array( 'ticket_id' => self::number( 'Ticket ID.' ) ) + self::ticket_input(),
				'required'    => array( 'ticket_id' ),
				'destructive' => true,
			),
			'import-events'       => array(
				'label'       => 'Import many events',
				'description' => 'Add up to 50 simple one-time events at once, published straight away. Rows already imported are skipped. Use check_only first to see how the dates are read.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'manage_options' ),
				'run'         => 'import_events',
				'input'       => array(
					'rows'       => self::rows(
						'One row per event.',
						self::fields(
							'Event.',
							array(
								'title'       => self::text( 'Title.' ),
								'description' => self::text( 'Description.' ),
								'start_date'  => self::text( 'YYYY-MM-DD.' ),
								'start_time'  => self::text( 'HH:MM. Left out means all day.' ),
								'end_date'    => self::text( 'YYYY-MM-DD.' ),
								'end_time'    => self::text( 'HH:MM.' ),
								'location'    => self::text( 'Place name.' ),
								'address'     => self::text( 'Address.' ),
								'image'       => self::text( 'Web address of a picture.' ),
							),
							array( 'title', 'start_date' )
						),
						50
					),
					'check_only' => self::flag( 'Only check, add nothing.' ),
				),
				'required'    => array( 'rows' ),
			),
			'import-from-url'     => array(
				'label'       => 'Import event from a web page',
				'description' => 'Read one event from a public web page and add it.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'manage_options' ),
				'run'         => 'import_from_url',
				'input'       => array( 'url' => self::text( 'Web address of the event page.' ) ),
				'required'    => array( 'url' ),
			),
			'update-settings'     => array(
				'label'       => 'Update settings',
				'description' => 'Change EventKoi settings, by the names under general_settings in get-settings. Emails and submissions use update-email-settings. Keys, payment accounts, license and user permissions cannot be changed.',
				'needs'       => array( 'write' ),
				'caps'        => array( 'eventkoi_settings_defaults' ),
				'run'         => 'update_settings',
				'input'       => array( 'settings' => self::fields( 'Settings to change, name to value.' ) ),
				'required'    => array( 'settings' ),
				'destructive' => true,
			),
			'update-email-settings' => array(
				'label'       => 'Update email settings',
				'description' => 'Change who gets which email, email texts, and who can submit events, by the names under email_settings in get-settings.',
				'needs'       => array( 'write', 'people', 'sensitive' ),
				'caps'        => array( 'eventkoi_settings_emails', 'eventkoi_settings_submissions' ),
				'confirm'     => 'about_guarded_settings',
				'run'         => 'update_guarded_settings',
				'input'       => array( 'settings' => self::fields( 'Settings to change, name to value.' ) ),
				'required'    => array( 'settings' ),
			),
			'list-attendees'      => array(
				'label'       => 'List attendees',
				'description' => 'People who have an RSVP or a ticket for an event, with check-in status. This is personal information.',
				'needs'       => array( 'people' ),
				'caps'        => array( 'eventkoi_attendees_view' ),
				'run'         => 'list_attendees',
				'input'       => array(
					'event_id' => self::number( 'Event ID.' ),
					'date_id'  => self::number( 'Only one date, from list-event-dates.' ),
					'page'     => self::number( 'Page, from 1.' ),
					'per_page' => array( 'maximum' => 200 ) + self::number( 'RSVPs and tickets per page, up to 200. Default 100.' ),
				),
				'required'    => array( 'event_id' ),
			),
			'list-orders'         => array(
				'label'       => 'List orders',
				'description' => 'Ticket orders, newest first. Archived orders are left out unless you ask for them. This is personal information.',
				'needs'       => array( 'people' ),
				'caps'        => array( 'eventkoi_orders_view' ),
				'run'         => 'list_orders',
				'input'       => array(
					'event_id' => self::number( 'Only this event.' ),
					'search'   => self::text( 'Customer name, email or order number.' ),
					'archived' => self::flag( 'True for only the archived orders.' ),
					'page'     => self::number( 'Page, from 1.' ),
					'per_page' => array( 'maximum' => 50 ) + self::number( 'Orders per page, up to 50. Default 20.' ),
				),
			),
			'get-order'           => array(
				'label'       => 'Get order',
				'description' => 'One order with its tickets, customer and notes. This is personal information.',
				'needs'       => array( 'people' ),
				'caps'        => array( 'eventkoi_orders_view' ),
				'run'         => 'get_order',
				'input'       => array( 'order_id' => self::text( 'Order ID from list-orders.' ) ),
				'required'    => array( 'order_id' ),
			),
			'add-attendee'        => array(
				'label'       => 'Add attendee',
				'description' => 'Give someone a ticket by hand, without payment. No email is sent unless send_email is on, which has to be confirmed first.',
				'needs'       => array( 'write', 'people' ),
				'caps'        => array( 'eventkoi_orders_manage' ),
				'confirm'     => 'about_add_attendee',
				'run'         => 'add_attendee',
				'input'       => array(
					'event_id'   => self::number( 'Event ID.' ),
					'ticket_id'  => self::number( 'Ticket ID from list-tickets.' ),
					'name'       => self::text( 'Full name.' ),
					'email'      => self::text( 'Email address.' ),
					'quantity'   => array( 'maximum' => 100 ) + self::number( 'How many tickets. Default 1.' ),
					'date_id'    => self::number( 'Which date, for an event with several dates. From list-event-dates.' ),
					'send_email' => self::flag( 'Email them the ticket with its check-in code. Only when the user asks for it. Default off.' ),
				),
				'required'    => array( 'event_id', 'ticket_id', 'name' ),
			),
			'update-order-customer' => array(
				'label'       => 'Update order customer',
				'description' => 'Correct the name or email of the person who placed an order. A new email address has to be confirmed. No email is sent.',
				'needs'       => array( 'write', 'people', 'sensitive' ),
				'caps'        => array( 'eventkoi_orders_manage' ),
				'confirm'     => 'about_update_order_customer',
				'run'         => 'update_order_customer',
				'input'       => array(
					'order_id' => self::text( 'Order ID.' ),
					'name'     => self::text( 'Full name.' ),
					'email'    => self::text( 'Email address.' ),
				),
				'required'    => array( 'order_id' ),
				'destructive' => true,
			),
			'update-attendee'     => array(
				'label'       => 'Update attendee',
				'description' => 'Correct the name or email on a ticket.',
				'needs'       => array( 'write', 'people' ),
				'caps'        => array( 'eventkoi_attendees_manage' ),
				'run'         => 'update_attendee',
				'input'       => array(
					'attendee_id' => self::number( 'Ticket attendee ID from list-attendees.' ),
					'name'        => self::text( 'Full name.' ),
					'email'       => self::text( 'Email address.' ),
				),
				'required'    => array( 'attendee_id' ),
				'destructive' => true,
			),
			'check-in'            => array(
				'label'       => 'Check in',
				'description' => 'Check people in, or undo it.',
				'needs'       => array( 'write', 'people' ),
				'caps'        => array( 'eventkoi_attendees_manage' ),
				'run'         => 'check_in',
				'input'       => array(
					'type'         => self::text( 'Whether the IDs are RSVPs or ticket attendees.', array( 'rsvp', 'ticket' ) ),
					'attendee_ids' => self::ids( 'IDs from list-attendees.' ),
					'checked_in'   => self::flag( 'True to check in, false to undo. Default true.' ),
				),
				'required'    => array( 'type', 'attendee_ids' ),
			),
			'update-rsvps'        => array(
				'label'       => 'Update RSVPs',
				'description' => 'Set RSVPs to going, maybe or not going.',
				'needs'       => array( 'write', 'people' ),
				'caps'        => array( 'eventkoi_attendees_manage' ),
				'run'         => 'update_rsvps',
				'input'       => array(
					'rsvp_ids' => self::ids( 'IDs from list-attendees.' ),
					'status'   => self::text( 'New answer.', array( 'going', 'maybe', 'not_going' ) ),
				),
				'required'    => array( 'rsvp_ids', 'status' ),
				'destructive' => true,
			),
			'archive-order'       => array(
				'label'       => 'Archive order',
				'description' => 'Archive an order, or bring it back. Its tickets stop counting, and a WooCommerce order is cancelled.',
				'needs'       => array( 'write', 'people', 'sensitive' ),
				'caps'        => array( 'eventkoi_orders_manage' ),
				'confirm'     => 'about_archive_order',
				'run'         => 'archive_order',
				'input'       => array(
					'order_id' => self::text( 'Order ID.' ),
					'archived' => self::flag( 'True to archive, false to bring back. Default true.' ),
				),
				'required'    => array( 'order_id' ),
			),
			'delete-events'       => array(
				'label'       => 'Delete events for good',
				'description' => 'Permanently delete events that are already in the trash. Cannot be undone.',
				'needs'       => array( 'write', 'sensitive' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'confirm'     => 'about_delete_events',
				'run'         => 'delete_events',
				'input'       => array( 'event_ids' => self::ids( 'Events in the trash.' ) ),
				'required'    => array( 'event_ids' ),
			),
			'delete-ticket'       => array(
				'label'       => 'Delete ticket',
				'description' => 'Permanently delete a ticket type.',
				'needs'       => array( 'write', 'sensitive' ),
				'caps'        => array( 'eventkoi_events_edit' ),
				'confirm'     => 'about_delete_ticket',
				'run'         => 'delete_ticket',
				'input'       => array( 'ticket_id' => self::number( 'Ticket ID.' ) ),
				'required'    => array( 'ticket_id' ),
			),
			'delete-rsvps'        => array(
				'label'       => 'Delete RSVPs',
				'description' => 'Permanently delete RSVPs.',
				'needs'       => array( 'write', 'people', 'sensitive' ),
				'caps'        => array( 'eventkoi_attendees_manage' ),
				'confirm'     => 'about_delete_rsvps',
				'run'         => 'delete_rsvps',
				'input'       => array( 'rsvp_ids' => self::ids( 'IDs from list-attendees.' ) ),
				'required'    => array( 'rsvp_ids' ),
			),
			'resend-confirmation' => array(
				'label'       => 'Resend confirmation email',
				'description' => 'Email the confirmation again to a ticket customer or to RSVPs.',
				'needs'       => array( 'write', 'people', 'sensitive' ),
				'caps'        => array( 'eventkoi_orders_manage', 'eventkoi_attendees_manage' ),
				'confirm'     => 'about_resend',
				'run'         => 'resend_confirmation',
				'input'       => array(
					'order_id' => self::text( 'Ticket order to email.' ),
					'rsvp_ids' => self::ids( 'RSVPs to email.' ),
				),
			),
		);

		return $tools;
	}

	/**
	 * What can be set on an event.
	 *
	 * @return array
	 */
	private static function event_input(): array {
		$input = array(
			'title'             => self::text( 'Title.' ),
			'description'       => self::text( 'Full description. Simple HTML.' ),
			'excerpt'           => self::text( 'Short summary, plain text.' ),
			'status'            => self::text( 'Publishing status.', array( 'draft', 'publish', 'pending' ) ),
			'dates'             => self::rows(
				'When it happens. One entry for a single event, also when it runs over several days. Several entries for several separate dates.',
				self::fields(
					'Date.',
					array(
						'start'   => self::text( 'YYYY-MM-DD HH:MM, or YYYY-MM-DD for all day.' ),
						'end'     => self::text( 'YYYY-MM-DD HH:MM, or YYYY-MM-DD for all day (the last day included). Can be left out.' ),
						'all_day' => self::flag( 'All day.' ),
					),
					array( 'start' )
				)
			),
			'to_be_confirmed'   => self::flag( 'Show "date and time to be confirmed" in place of the date.' ),
			'tbc_note'          => self::text( 'Own wording for "to be confirmed".' ),
			'show_timezone'     => self::flag( 'Show the time zone on the event page.' ),
			'locations'         => self::rows( 'Where it happens. Replaces all current locations; an empty list removes them.', self::location_input(), 20 ),
			'attendance'        => self::text( 'How people attend.', array( 'none', 'rsvp', 'tickets' ) ),
			'one_signup_for_all_dates' => self::flag( 'One RSVP covers every date of an event with several dates. Tickets always cover the whole event. Best decided before anyone signs up.' ),
			'rsvp'              => self::fields(
				'RSVP settings.',
				array(
					'capacity'       => self::number( 'Places. 0 means no limit.', 0 ),
					'show_count'     => self::flag( 'Show how many are going.' ),
					'show_remaining' => self::flag( 'Show places left.' ),
					'allow_guests'   => self::flag( 'Let people bring guests.' ),
					'max_guests'     => self::number( 'Most guests per person.', 0 ),
					'allow_edit'     => self::flag( 'Let people change their answer.' ),
					'opens'          => self::text( 'YYYY-MM-DD HH:MM, or empty for right away.' ),
					'closes'         => self::text( 'YYYY-MM-DD HH:MM, or empty for no closing time.' ),
					'auto_account'         => self::flag( 'Make a website account for people who RSVP.' ),
					'guest_details'        => self::text( 'Ask for the name of each guest.', array( 'off', 'optional', 'required' ) ),
					'guest_email_required' => self::flag( 'Each guest must also give an email address.' ),
				)
			),
			'ticket_settings'   => self::fields(
				'Settings for all tickets of the event. Ticket types themselves use create-ticket.',
				array(
					'event_capacity' => self::number( 'Places over all ticket types. 0 means no limit.', 0 ),
					'show_remaining' => self::flag( 'Show tickets left.' ),
					'terms'          => self::text( 'Terms and conditions. Simple HTML.' ),
					'terms_required' => self::flag( 'Buyers must accept the terms.' ),
					'agreements'     => self::rows(
						'Extra tick boxes at checkout. Replaces the current ones.',
						self::fields(
							'Tick box.',
							array(
								'text'     => self::text( 'Text. Simple HTML.' ),
								'required' => self::flag( 'Buyers must tick it.' ),
							),
							array( 'text' )
						),
						20
					),
					'auto_account'            => self::flag( 'Make a website account for buyers.' ),
					'show_sold_out'           => self::flag( 'Keep showing tickets that are sold out.' ),
					'show_upcoming'           => self::flag( 'Show tickets that are not on sale yet.' ),
					'show_ended'              => self::flag( 'Keep showing tickets whose sale has ended.' ),
					'attendee_details'        => self::text( 'Ask who each ticket is for.', array( 'off', 'optional', 'required' ) ),
					'attendee_email_required' => self::flag( 'Each attendee must also give an email address.' ),
				)
			),
			'confirmation_note' => self::text( 'Extra message in the confirmation email. Simple HTML.' ),
		);

		return $input;
	}

	/**
	 * What a location holds.
	 *
	 * @return array
	 */
	private static function location_input(): array {
		return self::fields(
			'Location.',
			array(
				'type'        => self::text( 'A place or an online link. Default physical.', array( 'physical', 'virtual' ) ),
				'name'        => self::text( 'Place name.' ),
				'address1'    => self::text( 'Address line 1.' ),
				'address2'    => self::text( 'Address line 2.' ),
				'city'        => self::text( 'City.' ),
				'state'       => self::text( 'State or region.' ),
				'zip'         => self::text( 'Postcode.' ),
				'country'     => self::text( 'Country.' ),
				'virtual_url' => self::text( 'Link for an online event.' ),
				'map_link'    => self::text( 'Google Maps link.' ),
			)
		);
	}

	/**
	 * What can be set on a calendar.
	 *
	 * @return array
	 */
	private static function calendar_input(): array {
		return array(
			'name'            => self::text( 'Name.' ),
			'slug'            => self::text( 'Part of the web address.' ),
			'description'     => self::text( 'Description.' ),
			'color'           => self::text( 'Hex colour, such as #477C97.' ),
			'display'         => self::text( 'How it opens.', array( 'calendar', 'list' ) ),
			'timeframe'       => self::text( 'View it opens in.', array( 'month', 'week' ) ),
			'startday'        => self::text( 'First day of the week.', array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' ) ),
			'calendar_filter' => self::flag( 'Show the filter.' ),
			'show_timezone'   => self::flag( 'Show the time zone.' ),
			'list_per_page'   => self::number( 'Events per page in the list.' ),
		);
	}

	/**
	 * What can be set on a ticket type.
	 *
	 * @return array
	 */
	private static function ticket_input(): array {
		return array(
			'name'          => self::text( 'Name.' ),
			'description'   => self::text( 'Description.' ),
			'price'         => array(
				'type'        => 'number',
				'minimum'     => 0,
				'description' => 'Price in the site currency. 0 is free.',
			),
			'quantity'      => array(
				'type'        => array( 'integer', 'null' ),
				'minimum'     => 0,
				'description' => 'How many there are. Null means no limit.',
			),
			'max_per_order' => array(
				'type'        => array( 'integer', 'null' ),
				'minimum'     => 1,
				'description' => 'Most per order. Null means no limit.',
			),
			'sale_starts'   => self::text( 'YYYY-MM-DD HH:MM, or empty for right away.' ),
			'sale_ends'     => self::text( 'YYYY-MM-DD HH:MM, or empty for no end.' ),
			'active'        => self::flag( 'Off takes the ticket off the event page without deleting it.' ),
		);
	}
}
