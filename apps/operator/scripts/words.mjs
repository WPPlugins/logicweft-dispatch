// Writes src/Operator/Words.php from src/words.ts (`pnpm words`). Every placeholder needs a translators note in ABOUT.
import { readFileSync, writeFileSync } from 'node:fs';

const text = readFileSync('src/words.ts', 'utf8');
const body = text.slice(text.indexOf('= {') + 3, text.lastIndexOf('} as const'));
const entries = [];
for (const line of body.split('\n')) {
  const m = line.match(/^\s+([A-Za-z0-9]+): '((?:[^'\\]|\\.)*)',$/);
  if (m) entries.push([m[1], m[2].replace(/\\'/g, "'")]);
}
const ABOUT = {
  pendingSync: ['number of changes'], synced: ['number of changes'], syncDropped: ['number of changes'],
  tomorrowLoad: ['places booked', 'places in all'], slotLoad: ['orders booked', 'capacity'], orderCount: ['number of orders'],
  items: ['number of items'], alertOverCapacity: ['number of slots'], alertSlotConflict: ['number of orders'],
  alertNoSlot: ['number of orders'], nextStatus: ['status name'], orderTitle: ['order number'], historyRow: ['previous status', 'new status'],
  cashDue: ['amount'], cashCollected: ['amount'], statusSaved: ['status name'], printedAt: ['time'], slipsToPrint: ['number of slips'],
  handedOver: ['order number'], waiting: ['number of orders'], delivered: ['order number'], failed: ['order number'],
  pausedUntil: ['delivery, pickup or both', 'date and time'], closedFromTo: ['delivery, pickup or both', 'start', 'end'],
  dcHeading: ['date'], dcClosed: ['date'], cashMissing: ['number of orders'], orders: ['number of orders'],
  chkOpen: ['number of orders'], chkNotCollected: ['number of orders'], chkCashMissing: ['number of orders'],
  carryOver: ['date'], signedInAs: ['user name and role'], signOutPending: ['number of changes'], version: ['version number'],
  newOrders: ['number of orders'],
};
const lines = entries.map(([key, value]) => {
  const ph = [...value.matchAll(/%(?:(\d+)\$)?([sd])/g)];
  let note = null;
  if (ph.length > 0) {
    const about = ABOUT[key];
    if (!about) throw new Error(`No translators note for ${key}`);
    note = ph.length === 1 ? `/* translators: %${ph[0][2]}: ${about[0]}. */` : `/* translators: ${ph.map((p, i) => `${p[1] ?? i + 1}: ${about[i]}`).join(', ')}. */`;
  }
  const php = value.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
  const row = `\t\t\t'${key}' => __( '${php}', 'logicweft-dispatch' ),`;
  return note ? `\t\t\t${note}\n${row}` : row;
});
writeFileSync('../../src/Operator/Words.php', `<?php
/**
 * The Operator App's words, translated.
 *
 * @package LogicWeft\\Dispatch
 */

declare(strict_types=1);

namespace LogicWeft\\Dispatch\\Operator;

/**
 * Same keys and English text as apps/operator/src/words.ts (written by \`pnpm words\`; a Vitest test keeps them in
 * step). Built in the user's locale and sent in the config, so the app needs no JavaScript translation files.
 */
final class Words {

	/**
	 * Every word, by key.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
${lines.join('\n')}
		);
	}
}
`);
