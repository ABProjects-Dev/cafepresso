<?php
/**
 * Channel contract.
 *
 * @package CafePresso\CafeCore
 */

declare(strict_types=1);

namespace CafePresso\CafeCore\Notifications\Channels;

use CafePresso\CafeCore\Notifications\Event;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One way of telling somebody something.
 *
 * A channel is small on purpose: it answers "can I?" and "send it", and it never
 * decides whether the event is interesting. The dispatcher owns that decision, so
 * turning email off does not require touching the email code, and adding a channel
 * (a Telegram bot, a webhook) is one class plus one filter.
 *
 * `send()` returns a result array instead of throwing: a dead SMTP host is a
 * normal Tuesday, not an exceptional condition, and the caller has to record it
 * either way.
 */
interface Channel {

	/**
	 * Slug used in `Schema` (`notifications.channels`) and in the log.
	 *
	 * @return string
	 */
	public function slug(): string;

	/**
	 * Translated name for the admin screen.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Whether this channel can deliver the given event at all.
	 *
	 * Checked before sending and before logging, so "SMS is on but there is no
	 * provider key" shows up as a configuration problem rather than a send that
	 * quietly did nothing.
	 *
	 * @param Event $event Event.
	 * @return bool
	 */
	public function supports( Event $event ): bool;

	/**
	 * Why the channel would skip this event, or '' when it would not.
	 *
	 * @param Event $event Event.
	 * @return string
	 */
	public function skip_reason( Event $event ): string;

	/**
	 * Delivers the event.
	 *
	 * @param Event $event Event.
	 * @return array{ok:bool,error:string}
	 */
	public function send( Event $event ): array;
}
