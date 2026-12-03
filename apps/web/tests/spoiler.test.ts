import { afterEach, describe, expect, it } from 'vitest';
import { createApp, h, nextTick } from 'vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import { useSession } from '@/composables/useSession';
import { entryView } from '@/lib/library';
import { hidesSpoiler } from '@/lib/spoiler';
import type { LibraryEntry, User } from '@/api/types';

const reader = (patch: Partial<User> = {}): User => ({
  id: 1,
  name: 'Leitor',
  email: 'leitor@example.test',
  email_verified_at: null,
  ...patch,
});

describe('hidesSpoiler', () => {
  it('esconde só o que está marcado e não é de quem lê', () => {
    expect(hidesSpoiler(true, 2, reader())).toBe(true);
    expect(hidesSpoiler(false, 2, reader())).toBe(false);
    expect(hidesSpoiler(undefined, 2, reader())).toBe(false);
    expect(hidesSpoiler(true, 1, reader())).toBe(false);
  });

  it('respeita a preferência da conta e esconde para visitantes', () => {
    expect(hidesSpoiler(true, 2, reader({ show_spoilers: true }))).toBe(false);
    expect(hidesSpoiler(true, 2, null)).toBe(true);
    // Citações não têm autor no aviso: escondidas para todos, menos quem pediu para ver.
    expect(hidesSpoiler(true, undefined, reader())).toBe(true);
  });
});

describe('SpoilerGuard', () => {
  const { user } = useSession();
  let root: HTMLElement | undefined;

  const mount = (props: { spoiler?: boolean; ownerId?: number }) => {
    root = document.createElement('div');
    document.body.append(root);
    createApp({ render: () => h(SpoilerGuard, props, { default: () => h('p', 'Segredo') }) }).mount(
      root,
    );
    return root;
  };

  afterEach(() => {
    root?.remove();
    user.value = null;
  });

  it('mostra o aviso e revela o texto com um clique', async () => {
    user.value = reader();
    const el = mount({ spoiler: true, ownerId: 2 });
    expect(el.textContent).toContain('Contém spoiler · mostrar');
    expect(el.textContent).not.toContain('Segredo');

    el.querySelector('button')!.click();
    await nextTick();
    expect(el.textContent).toContain('Segredo');
  });

  it('não esconde a própria resenha nem quando a conta pede para ver', () => {
    user.value = reader();
    expect(mount({ spoiler: true, ownerId: 1 }).textContent).toBe('Segredo');
    root?.remove();

    user.value = reader({ show_spoilers: true });
    expect(mount({ spoiler: true, ownerId: 2 }).textContent).toBe('Segredo');
  });

  it('sem marcação, o texto aparece direto', () => {
    expect(mount({ spoiler: false, ownerId: 2 }).textContent).toBe('Segredo');
  });
});

describe('entryView', () => {
  it('leva o aviso da resenha atual e o autor', () => {
    const entry = {
      id: 1,
      user_id: 7,
      franchise_id: 1,
      franchise: { id: 1, title: 'Frieren', title_english: null, image: null },
      status_id: null,
      status: null,
      progress: null,
      score: null,
      favorite: false,
      visibility: 'public',
      created_at: '2024-01-10T12:00:00Z',
      updated_at: '2024-01-10T12:00:00Z',
      reviews: [
        {
          id: 3,
          review: 'O final...',
          visibility: 'public',
          version_number: 1,
          is_current: true,
          contains_spoilers: true,
          created_at: '2024-01-10T12:00:00Z',
        },
      ],
    } as LibraryEntry;

    const view = entryView(entry);
    expect(view.reviewSpoiler).toBe(true);
    expect(view.ownerId).toBe(7);
  });
});
