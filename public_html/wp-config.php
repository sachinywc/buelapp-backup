<?php
//Begin Really Simple Security session cookie settings
@ini_set('session.cookie_httponly', true);
@ini_set('session.cookie_secure', true);
@ini_set('session.use_only_cookies', true);
//END Really Simple Security cookie settings
//Begin Really Simple Security key
define('RSSSL_KEY', 'CKI9zuEFIavdcwlgN7qenDlBEQ2FLcxVc3igroWZ7W5AE5fmiUu04KhWwxMjxyJ2');
//END Really Simple Security key
define( 'WP_CACHE', true );

/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the website, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * ABSPATH
 *
 * @link https://developer.wordpress.org/advanced-administration/wordpress/wp-config/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'buelapp_wp377' );

/** Database username */
define( 'DB_USER', 'buelapp_wp377' );

/** Database password */
define( 'DB_PASSWORD', '2VO6Tk9coFOq' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define('AUTH_KEY','2b|Af7lT/=X9|[-<qA`K8-rM*dL(F=Jh*r@#T~mYl[s+P#+4?H|;dz}t864y}@B:');
define('SECURE_AUTH_KEY',')-n:^-Fs@&47sN/lVycp{UhABXOkA^6BHxkOt_WyEy0--g@[bD|)W1!xp6s9V=+2');
define('LOGGED_IN_KEY','DNOYEe=..^Z))nPz7;y.kpSM6jb_o2;wQ)J?Z~i[Eg]MV&n^ln8M,Umac&.2+9yr');
define('NONCE_KEY','=9td;OlY iQv?Do`!COeQ,tV{UB9!6=8p+-=I#.@m^kF,yaRHNxEpt5%:n=a$-u.');
define('AUTH_SALT','5zrr}l,-dk:1Jt#qT-|D`LKuKP>r*/I[lPIOPTL-/vq|u,0=X:|&tb3#lMX^wHK/');
define('SECURE_AUTH_SALT','b8=kRoBQ,0qt|$Uf+ H.-_Hgt~3q8HZFp:P4n-J+e03eg8K.xq8w;MI.R3T?@cl(');
define('LOGGED_IN_SALT','Kcm*y:(gs|o~p?zsH}:Sc&=Mn|k+a(_oR~]j9oTWGNjI&XkI3vFH@*D{o4g2BKE=');
define('NONCE_SALT','YIn9I  &z@d<v+#U:@5C2-QB=UexnhLeA>AP69>9=>#<PW^m-H0LTcgrI@T:sr%;');

/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 *
 * At the installation time, database tables are created with the specified prefix.
 * Changing this value after WordPress is installed will make your site think
 * it has not been installed.
 *
 * @link https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#table-prefix
 */
$table_prefix = 'wp_';

/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/
 */
define( 'WP_DEBUG', false );

/* Add any custom values between this line and the "stop editing" line. */



define('WPFC_CLEAR_CACHE_AFTER_THEME_UPDATE', true);
/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';

@ini_set('upload_max_size' , '128M');
@ini_set('post_max_size', '256M');
@ini_set('max_execution_time', '300');
@ini_set('max_input_time', '300');
