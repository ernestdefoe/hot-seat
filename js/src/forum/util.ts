import app from 'flarum/forum/app';
import type { ApiPayloadSingle } from 'flarum/common/Store';
import type Seat from './models/Seat';
import type Remark from './models/Remark';

/** POSTs one of the named actions and puts the answer (the Hot Seat or remark, as it is now) in the store. */
export function act(
  type: 'hot-seats' | 'hot-seat-remarks',
  id: string,
  action: string,
  attributes: Record<string, unknown> = {}
): Promise<Seat | Remark> {
  return app
    .request<ApiPayloadSingle>({
      method: 'POST',
      url: `${app.forum.attribute('apiUrl')}/${type}/${id}/${action}`,
      body: { data: { attributes } },
    })
    .then((payload) => app.store.pushPayload<Seat | Remark>(payload));
}

/** "19 h left", "12 min left": the time to a moment, short. */
export function timeLeft(to: Date | undefined, now: number = Date.now()): string {
  if (!to) return '';
  const minutes = Math.max(0, Math.round((to.getTime() - now) / 60000));
  if (minutes >= 120) return app.translator.trans('ernestdefoe-hot-seat.forum.time.hours_left', { count: Math.round(minutes / 60) }, true);

  return app.translator.trans('ernestdefoe-hot-seat.forum.time.minutes_left', { count: minutes }, true);
}

/** A date for an <input type="datetime-local"> in the viewer's own time zone. */
export function localInput(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}
