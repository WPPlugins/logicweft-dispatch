<?php
/**
 * Print view body: packing slips, one per page.
 *
 * @package LogicWeft\Dispatch
 *
 * @var array<string, mixed> $args Page data from Printing\PrintPage::slips().
 */

defined( 'ABSPATH' ) || exit;

$lwdispatch_slips = is_array( $args['slips'] ?? null ) ? $args['slips'] : array();
?>
<?php if ( array() === $lwdispatch_slips ) : ?>
	<p><?php esc_html_e( 'No orders to print.', 'logicweft-dispatch' ); ?></p>
<?php endif; ?>
<?php foreach ( $lwdispatch_slips as $lwdispatch_slip ) : ?>
<section class="lwdispatch-print-slip">
	<p class="lwdispatch-print-muted"><?php echo esc_html( (string) $args['store'] ); ?></p>
	<h1>
		<?php
		/* translators: %s: order number. */
		echo esc_html( sprintf( __( 'Order #%s', 'logicweft-dispatch' ), (string) $lwdispatch_slip['number'] ) );
		?>
	</h1>
	<p><strong><?php echo esc_html( (string) $lwdispatch_slip['method'] ); ?></strong> · <?php echo esc_html( (string) $lwdispatch_slip['slot'] ); ?></p>
	<p>
		<?php echo esc_html( (string) $lwdispatch_slip['name'] ); ?><br>
		<?php foreach ( (array) $lwdispatch_slip['address'] as $lwdispatch_line ) : ?>
			<?php echo esc_html( (string) $lwdispatch_line ); ?><br>
		<?php endforeach; ?>
		<?php echo esc_html( (string) $lwdispatch_slip['phone'] ); ?>
	</p>
	<?php if ( '' !== (string) $lwdispatch_slip['due'] ) : ?>
		<p><strong>
		<?php
		/* translators: %s: amount to collect. */
		echo esc_html( sprintf( __( 'Cash on delivery: collect %s', 'logicweft-dispatch' ), (string) $lwdispatch_slip['due'] ) );
		?>
		</strong></p>
	<?php endif; ?>
	<?php if ( '' !== trim( (string) $lwdispatch_slip['note'] ) ) : ?>
		<p><strong><?php esc_html_e( 'Customer note:', 'logicweft-dispatch' ); ?></strong> <?php echo esc_html( (string) $lwdispatch_slip['note'] ); ?></p>
	<?php endif; ?>
	<table>
		<thead><tr><th class="lwdispatch-print-box"></th><th class="lwdispatch-print-num"><?php esc_html_e( 'Qty', 'logicweft-dispatch' ); ?></th><th><?php esc_html_e( 'Product', 'logicweft-dispatch' ); ?></th><th><?php esc_html_e( 'SKU', 'logicweft-dispatch' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( (array) $lwdispatch_slip['lines'] as $lwdispatch_item ) : ?>
			<tr>
				<td class="lwdispatch-print-box">☐</td>
				<td class="lwdispatch-print-num"><?php echo esc_html( (string) $lwdispatch_item['qty'] ); ?></td>
				<td><?php echo esc_html( (string) $lwdispatch_item['name'] ); ?></td>
				<td><?php echo esc_html( (string) $lwdispatch_item['sku'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</section>
<?php endforeach; ?>
