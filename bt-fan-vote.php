<?php

/**
 * Plugin Name:       Black Tartan Fan Vote
 * Description:       Shared fan voting for You Pick The Lineup. Each email gets ten votes across every city.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Black Tartan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bt-fan-vote
 *
 * @package BlackTartan\FanVote
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('BT_FAN_VOTE_VERSION', '0.1.0');
define('BT_FAN_VOTE_DB_VERSION', '1');
define('BT_FAN_VOTE_FILE', __FILE__);
define('BT_FAN_VOTE_DIR', plugin_dir_path(__FILE__));
define('BT_FAN_VOTE_URL', plugin_dir_url(__FILE__));

require BT_FAN_VOTE_DIR . 'includes/Autoloader.php';

BlackTartan\FanVote\Autoloader::register();

register_activation_hook(BT_FAN_VOTE_FILE, [BlackTartan\FanVote\Activator::class, 'activate']);
register_deactivation_hook(BT_FAN_VOTE_FILE, [BlackTartan\FanVote\Activator::class, 'deactivate']);

BlackTartan\FanVote\Plugin::boot();
