<?php
/**
 * Print view body: a pick list (product totals for a slot).
 *
 * @package LogicWeft\Dispatch
 *
 * @var array<string, mixed> $args Page data from Printing\PrintPage::picklist().
 */

defined( 'ABSPATH' ) || exit;

$lwdispatch_lines  = is_array( $args['lines'] ?? null ) ? $args['lines'] : array();
$lwdispatch_orders = is_array( $args['orders'] ?? null ) ? $args['orders'] : array();
?>
<h1><?php esc_html_e( 'Pick list', 'logicweft-dispatch' ); ?></h1>
<p class="lwdispatch-print-muted"><?php echo esc_html( (string) $args['date'] . ' · ' . (string) $args['slot'] ); ?> ·
	<?php
	/* translators: %d: number of orders. */
	echo esc_html( sprintf( _n( '%d order', '%d orders', count( $lwdispatch_orders ), 'logicweft-dispatch' ), count( $lwdispatch_orders ) ) );
	?>
</p>
<?php if ( array() === $lwdispatch_lines ) : ?>
	<p><?php esc_html_e( 'Nothing to pick for this slot.', 'logicweft-dispatch' ); ?></p>
<?php else : ?>
<table>
	<thead><tr><th class="lwdispatch-print-box"></th><th class="lwdispatch-print-num"><?php esc_html_e( 'Qty', 'logicweft-dispatch' ); ?></th><th><?php esc_html_e( 'Product', 'logicweft-dispatch' ); ?></th><th><?php esc_html_e( 'SKU', 'logicweft-dispatch' ); ?></th><th class="lwdispatch-print-num"><?php esc_html_e( 'Orders', 'logicweft-dispatch' ); ?></th></tr></thead>
	<tbody>
	<?php foreach ( $lwdispatch_lines as $lwdispatch_line ) : ?>
		<tr>
			<td class="lwdispatch-print-box">☐</td>
			<td class="lwdispatch-print-num"><?php echo esc_html( (string) $lwdispatch_line['qty'] ); ?></td>
			<td><?php echo esc_html( (string) $lwdispatch_line['name'] ); ?></td>
			<td><?php echo esc_html( (string) $lwdispatch_line['sku'] ); ?></td>
			<td class="lwdispatch-print-num"><?php echo esc_html( (string) $lwdispatch_line['orders'] ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<h2><?php esc_html_e( 'Orders', 'logicweft-dispatch' ); ?></h2>
<p>
	<?php
	echo esc_html(
		implode(
			', ',
			array_map( static fn( array $o ): string => '#' . $o['number'] . ' ' . $o['name'], $lwdispatch_orders )
		)
	);
	?>
</p>
<?php endif; ?>
