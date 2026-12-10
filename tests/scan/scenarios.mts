/**
 * Status: scenarios of its own for the browser leak and error scan
 *
 * Status has no list widget of the kind the generic scenarios use: its lists of users are fetched and
 * rendered again, as its own refresh does.
 *
 * Loaded by api/tests/scan/scenarios.mts, which describes what such a file exports and how its
 * scenarios are run.
 *
 * @link https://www.egroupware.org
 * @package status
 * @subpackage tests
 * @license http://opensource.org/licenses/gpl-license.php GPL - GNU General Public License
 */
import {inPage} from '../../../api/tests/scan/egw.mts';
import type {AppScenarios} from '../../../api/tests/scan/scenarios.mts';

export const scenarios : AppScenarios = {
	'user list refresh': {iterate: d => d.evaluate(inPage(async(app : string, h) =>
	{
		const w = window as any;
		// what the app's refresh() does, without its timer: fetch both lists and render them
		const data = await w.egw.request('EGroupware\\Status\\Ui::ajax_refresh', []);
		if (!data || !w.app.status?.et2) throw new Error('status: nothing to refresh, the app or its data is missing');
		w.app.status.updateContent(data.fav, data.list);
		await h.delay(100);
		await h.idle(app);
	}), 'status')},
};
