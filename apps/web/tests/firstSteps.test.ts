import { describe, expect, it } from 'vitest';
import type { Achievement } from '@/api/types';
import { firstSteps } from '@/lib/firstSteps';

const item = (key: string, group: Achievement['group'], earned = false): Achievement => ({
  key,
  name: key,
  description: '',
  icon: 'star',
  group,
  target: 1,
  progress: earned ? 1 : 0,
  earned_at: earned ? '2026-12-17T10:00:00Z' : null,
});

describe('firstSteps', () => {
  it('lista só os passos da trilha conhecidos, na ordem da API', () => {
    const steps = firstSteps([
      item('first_score', 'first_steps', true),
      item('library_10', 'goals'),
      item('first_anime', 'first_steps'),
      item('passo_futuro', 'first_steps'),
      item('first_steps_done', 'first_steps'),
    ]);
    expect(steps.map((step) => [step.key, step.done])).toEqual([
      ['first_score', true],
      ['first_anime', false],
    ]);
    expect(steps[0]!.title).toBe('Dê uma nota a um anime');
    expect(steps[0]!.howTo.length).toBeGreaterThan(0);
    expect(steps[0]!.go).toBe('Ir para a biblioteca');
  });
});
