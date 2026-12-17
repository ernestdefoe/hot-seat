import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import humanTime from 'flarum/common/helpers/humanTime';
import username from 'flarum/common/helpers/username';
import Stream from 'flarum/common/utils/Stream';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import PageStructure from 'flarum/forum/components/PageStructure';
import type Mithril from 'mithril';
import type Item from '../models/Item';

/** `/items`: everyone's items, newest first, and a field to add one for members who may. */
export default class ItemsPage extends Page {
  private items: Item[] = [];
  private loading = true;
  private more = false;
  private saving = false;
  private title = Stream('');

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    app.setTitle(app.translator.trans('ernestdefoe-hot-seat.forum.items.title', {}, true));
    this.load(0);
  }

  load(offset: number): void {
    this.loading = true;
    app.store
      .find<Item[]>('hot-seat-items', { page: { offset } })
      .then((items) => {
        this.items = [...this.items, ...items];
        this.more = !!items.payload?.links?.next;
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  view() {
    return (
      <PageStructure className="ItemsPage" sidebar={() => <IndexSidebar />}>
        <h1 className="ItemsPage-heading">{app.translator.trans('ernestdefoe-hot-seat.forum.items.title')}</h1>
        {app.forum.attribute<boolean>('hotSeatCanCreate') ? this.form() : null}
        {this.list()}
        {this.loading ? <LoadingIndicator /> : null}
        {this.more && !this.loading ? (
          <Button className="Button ItemsPage-more" onclick={() => this.load(this.items.length)}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.items.load_more')}
          </Button>
        ) : null}
      </PageStructure>
    );
  }

  form() {
    return (
      <form className="ItemsPage-form" onsubmit={this.submit.bind(this)}>
        <input
          className="FormControl"
          bidi={this.title}
          placeholder={app.translator.trans('ernestdefoe-hot-seat.forum.items.add_placeholder', {}, true)}
          aria-label={app.translator.trans('ernestdefoe-hot-seat.forum.items.add_placeholder', {}, true)}
        />
        <Button type="submit" className="Button Button--primary" loading={this.saving} disabled={!this.title().trim()}>
          {app.translator.trans('ernestdefoe-hot-seat.forum.items.add_button')}
        </Button>
      </form>
    );
  }

  list() {
    if (this.items.length === 0) {
      if (this.loading) return null;

      return <p className="ItemsPage-empty">{app.translator.trans('ernestdefoe-hot-seat.forum.items.empty')}</p>;
    }

    return (
      <ul className="ItemsPage-list">
        {this.items.map((item) => (
          <li className="ItemsPage-item" key={item.id()}>
            <span className="ItemsPage-title">{item.title()}</span>
            <span className="ItemsPage-meta">
              {app.translator.trans('ernestdefoe-hot-seat.forum.items.by', { name: username(item.user()) })} {humanTime(item.createdAt())}
            </span>
            {item.canDelete() ? (
              <Button className="Button Button--link ItemsPage-delete" icon="fas fa-trash-alt" onclick={() => this.remove(item)}>
                {app.translator.trans('ernestdefoe-hot-seat.forum.items.delete_button')}
              </Button>
            ) : null}
          </li>
        ))}
      </ul>
    );
  }

  submit(e: SubmitEvent): void {
    e.preventDefault();
    this.saving = true;
    app.store
      .createRecord<Item>('hot-seat-items')
      .save({ title: this.title().trim() })
      .then((item) => {
        this.items = [item, ...this.items];
        this.title('');
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.saving = false;
        m.redraw();
      });
  }

  remove(item: Item): void {
    if (!confirm(app.translator.trans('ernestdefoe-hot-seat.forum.items.delete_confirmation', {}, true))) return;

    item
      .delete()
      .then(() => {
        this.items = this.items.filter((other) => other !== item);
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => m.redraw());
  }
}
