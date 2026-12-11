import { describe, expect, it } from 'vitest';
import { useConfirm } from '@/composables/useConfirm';

const { confirm, request, answer } = useConfirm();

describe('confirmação', () => {
  it('espera a resposta e some da tela', async () => {
    const asked = confirm({ title: 'Apagar?', action: 'Apagar' });
    expect(request.value?.options.title).toBe('Apagar?');
    answer(true);
    expect(await asked).toBe(true);
    expect(request.value).toBeUndefined();
  });

  it('uma pergunta nova cancela a anterior', async () => {
    const first = confirm({ title: 'Primeira', action: 'Sim' });
    const second = confirm({ title: 'Segunda', action: 'Sim' });
    expect(await first).toBe(false);
    answer(false);
    expect(await second).toBe(false);
  });
});
