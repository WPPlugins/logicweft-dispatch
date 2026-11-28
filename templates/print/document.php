<?php
/**
 * A print view: a plain document around a pick list or packing slips (Printing\PrintPage).
 *
 * @package LogicWeft\Dispatch
 *
 * @var array<string, mixed> $args Page data; `template` names the body template.
 */

defined( 'ABSPATH' ) || exit;

$lwdispatch_body = in_array( $args['template'] ?? '', array( 'picklist.php', 'slips.php' ), true ) ? (string) $args['template'] : 'slips.php';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( (string) ( $args['title'] ?? '' ) ); ?></title>
<?php wp_print_styles( array( \LogicWeft\Dispatch\Printing\PrintPage::HANDLE ) ); ?>
</head>
<body>
<div class="lwdispatch-print-bar"><button type="button" data-lwdispatch-print><?php esc_html_e( 'Print', 'logicweft-dispatch' ); ?></button></div>
<?php load_template( __DIR__ . '/' . $lwdispatch_body, false, $args ); ?>
<?php wp_print_scripts( array( \LogicWeft\Dispatch\Printing\PrintPage::HANDLE ) ); ?>
</body>
</html>
