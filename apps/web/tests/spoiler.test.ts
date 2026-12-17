import { afterEach, describe, expect, it } from 'vitest';
import { createApp, h, nextTick } from 'vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import { useSession } from '@/composables/useSession';
import { entryView } from '@/lib/library';
import { textNotice } from '@/lib/spoiler';
import type { LibraryEntry, User } from '@/api/types';

const reader = (patch: Partial<User> = {}): User => ({
  id: 1,
  name: 'Leitor',
  email: 'leitor@example.test',
  email_verified_at: null,
  ...patch,
});

describe('textNotice', () => {
  it('esconde só o que está marcado e não é de quem lê', () => {
    expect(textNotice({ spoiler: true, ownerId: 2 }, reader())).toBe('Contém spoiler');
    expect(textNotice({ spoiler: false, ownerId: 2 }, reader())).toBe('');
    expect(textNotice({ ownerId: 2 }, reader())).toBe('');
    expect(textNotice({ spoiler: true, ownerId: 1 }, reader())).toBe('');
  });

  it('respeita a preferência da conta e esconde para visitantes', () => {
    expect(textNotice({ spoiler: true, ownerId: 2 }, reader({ show_spoilers: true }))).toBe('');
    expect(textNotice({ spoiler: true, ownerId: 2 }, null)).toBe('Contém spoiler');
    // Citações não têm autor no aviso: escondidas para todos, menos quem pediu para ver.
    expect(textNotice({ spoiler: true }, reader())).toBe('Contém spoiler');
  });

  it('esconde as resenhas dos animes escolhidos, mesmo para quem vê spoilers', () => {
    const me = reader({ show_spoilers: true, hidden_review_franchise_ids: [7] });
    expect(textNotice({ ownerId: 2, franchiseId: 7 }, me)).toBe('Resenha escondida');
    expect(textNotice({ ownerId: 2, franchiseId: 8 }, me)).toBe('');
    expect(textNotice({ ownerId: 1, franchiseId: 7 }, me)).toBe('');
    // Personagem não tem anime; API antiga não manda a lista.
    expect(textNotice({ ownerId: 2, franchiseId: null }, me)).toBe('');
    expect(textNotice({ ownerId: 2, franchiseId: 7 }, reader())).toBe('');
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
    expect(el.textContent).toContain('Contém spoiler.');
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
