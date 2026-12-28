<?php
/**
 * Stripe Completion In Progress Exception
 *
 * @package     EDD\Gateways\Stripe\Exceptions
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Gateways\Stripe\Exceptions;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Thrown when another request still holds the completion of an intent and its order is not settled yet.
 *
 * Never extend \EDD_Stripe_Gateway_Exception: that would count the request toward the card error limit.
 *
 * @since 3.7.4
 */
class CompletionInProgress extends \Exception {}
