<?php
/**
 * The Stripe Early Fraud Warning Email.
 *
 * @since 3.3.0
 * @package EDD
 * @subpackage Emails\Types
 */

namespace EDD\Emails\Types;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

/**
 * Class StripeEarlyFraudWarning
 *
 * @since 3.3.0
 * @since 3.7.4 Extends AdminOrderAlert.
 * @package EDD
 * @subpackage Emails
 */
class StripeEarlyFraudWarning extends AdminOrderAlert {

	/**
	 * The email ID.
	 *
	 * @var string
	 * @since 3.3.0
	 */
	protected $id = 'stripe_early_fraud_warning';
}
