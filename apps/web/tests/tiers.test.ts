import { describe, expect, it } from 'vitest';
import type { Tier } from '@/api/types';
import {
  applyTemplate,
  draftFromTiers,
  insertTier,
  moveTier,
  parseMinimum,
  removeTier,
  sameName,
  savedTemplate,
  scaleIssues,
  scalePayload,
  tierRange,
  tierTemplates,
  type TierDraft,
} from '@/lib/tiers';

const saved: Tier[] = [
  { id: 3, name: 'B', minimum_score: 7, rank: 2, color: 'pink' },
  { id: 1, name: 'S', minimum_score: 9, rank: 0 },
  { id: 2, name: 'A', minimum_score: 8.5, rank: 1 },
  { id: 4, name: 'F', minimum_score: 0, rank: 3 },
];
const names = (draft: TierDraft[]) => draft.map((tier) => tier.name);

describe('modelos salvos', () => {
  it('aplica nomes, notas e cores, mantendo os tiers da mesma posição', () => {
    const template = savedTemplate({
      id: 9,
      name: 'Meu',
      tiers: [
        { name: 'Amei', minimum_score: 7.5, color: 'pink' },
        { name: 'Resto', minimum_score: 0, color: 'inexistente' },
      ],
    });
    expect(scalePayload(applyTemplate(draftFromTiers(saved), template))).toEqual([
      { id: 1, name: 'Amei', minimum_score: 7.5, color: 'pink' },
      { id: 2, name: 'Resto', minimum_score: 0, color: null },
    ]);
  });

  it('copia os tiers de outra pessoa, que vêm sem id', () => {
    const draft = draftFromTiers([
      { name: 'Amei', minimum_score: 7.5, rank: 0, color: 'pink' },
      { name: 'Resto', minimum_score: 0, rank: 1, color: null },
    ]);
    expect(scalePayload(draft)).toEqual([
      { name: 'Amei', minimum_score: 7.5, color: 'pink' },
      { name: 'Resto', minimum_score: 0, color: null },
    ]);
  });

  it('reconhece o mesmo nome', () => {
    expect(sameName(' Meu Modelo', 'meu modelo ')).toBe(true);
    expect(sameName('Meu', 'Outro')).toBe(false);
  });
});

describe('escala de tiers', () => {
  it('monta o rascunho na ordem da escala, com a nota como se digita', () => {
    const draft = draftFromTiers(saved);
    expect(names(draft)).toEqual(['S', 'A', 'B', 'F']);
    expect(draft.map((tier) => tier.minimum)).toEqual(['9', '8,5', '7', '0']);
  });

  it('mantém cores próprias e descarta as que não conhece', () => {
    const draft = draftFromTiers([
      { id: 1, name: 'S', minimum_score: 9, rank: 0, color: '#1A2B3C' },
      { id: 2, name: 'A', minimum_score: 0, rank: 1, color: 'gold' },
    ]);
    expect(draft.map((tier) => tier.color)).toEqual(['#1A2B3C', null]);
  });

  it('aceita vírgula ou ponto na nota mínima', () => {
    expect(parseMinimum('8,5')).toBe(8.5);
    expect(parseMinimum(' 7.5 ')).toBe(7.5);
    expect(parseMinimum('abc')).toBeNull();
    expect(parseMinimum('-1')).toBeNull();
  });

  it('envia a ordem, os ids e a última faixa em 0', () => {
    const draft = draftFromTiers(saved);
    draft[0].name = '  Obra-prima ';
    draft[3].minimum = '3';
    expect(scalePayload(draft)).toEqual([
      { id: 1, name: 'Obra-prima', minimum_score: 9, color: null },
      { id: 2, name: 'A', minimum_score: 8.5, color: null },
      { id: 3, name: 'B', minimum_score: 7, color: 'pink' },
      { id: 4, name: 'F', minimum_score: 0, color: null },
    ]);
  });

  it('aponta o problema na linha em que ele está', () => {
    const draft = draftFromTiers(saved);
    draft[1].name = 's';
    draft[2].name = ' ';
    expect(scaleIssues(draft)).toEqual([
      { index: 1, message: 'Já existe um tier com este nome.' },
      { index: 2, message: 'Dê um nome a este tier.' },
    ]);
    draft[1].name = 'A';
    draft[2].name = 'B';
    const withMinimum = (minimum: string) => {
      draft[2].minimum = minimum;
      return scaleIssues(draft);
    };
    expect(withMinimum('9,5')).toEqual([
      { index: 2, message: 'A nota precisa ser menor que a do tier acima.' },
    ]);
    expect(withMinimum('7,25')).toEqual([{ index: 2, message: 'Use no máximo uma casa decimal.' }]);
    expect(withMinimum('0')).toEqual([{ index: 2, message: 'Só o último tier começa em 0.' }]);
    expect(withMinimum('11')).toEqual([{ index: 2, message: 'A nota vai de 0 a 10.' }]);
    expect(withMinimum('1,1')).toEqual([]);
    expect(withMinimum('8.2')).toEqual([]);
    expect(scaleIssues([])).toEqual([
      { index: null, message: 'A escala precisa de pelo menos um tier.' },
    ]);
  });

  it('mostra as notas que caem em cada tier', () => {
    const draft = draftFromTiers(saved);
    const ranges = () => draft.map((_, index) => tierRange(draft, index));
    expect(ranges()).toEqual(['9 a 10', '8,5 a 8,9', '7 a 8,4', '0 a 6,9']);
    draft[1].minimum = '8,9';
    expect(ranges()[1]).toBe('8,9');
    draft[1].minimum = 'x';
    expect(ranges().slice(1, 3)).toEqual(['', '']);
  });

  it('põe um tier novo entre os vizinhos, com nota no meio e nome livre', () => {
    const insert = (index: number) => insertTier(draftFromTiers(saved), index);
    const view = (draft: TierDraft[]) => draft.map((tier) => `${tier.name}:${tier.minimum}`);
    expect(view(insert(0))).toEqual(['Tier 5:9,5', 'S:9', 'A:8,5', 'B:7', 'F:0']);
    expect(view(insert(2))).toEqual(['S:9', 'A:8,5', 'Tier 5:7,7', 'B:7', 'F:0']);
    expect(view(insert(4))).toEqual(['S:9', 'A:8,5', 'B:7', 'F:3,5', 'Tier 5:0']);
    expect(insert(2)[2].id).toBeUndefined();
    for (const index of [0, 1, 2, 3, 4]) expect(scaleIssues(insert(index))).toEqual([]);
    const tight = draftFromTiers(saved);
    tight[1].minimum = '8,9';
    expect(insertTier(tight, 1)[1].minimum).toBe('');
    expect(view(insertTier([], 0))).toEqual(['Tier 1:0']);
  });

  it('subir e descer troca o tier, e as notas ficam na posição', () => {
    const draft = moveTier(draftFromTiers(saved), 1, -1);
    expect(names(draft)).toEqual(['A', 'S', 'B', 'F']);
    expect(draft.map((tier) => tier.minimum)).toEqual(['9', '8,5', '7', '0']);
    expect(draft.map((tier) => tier.id)).toEqual([2, 1, 3, 4]);
    const down = moveTier(draft, 2, 1);
    expect(down.map((tier) => tier.color)).toEqual([null, null, null, 'pink']);
    expect(moveTier(draft, 0, -1)).toBe(draft);
  });

  it('não remove o único tier', () => {
    const one = removeTier(draftFromTiers(saved), 0).slice(0, 1);
    expect(removeTier(one, 0)).toBe(one);
  });

  it('modelos reaproveitam os tiers atuais pela posição', () => {
    const three = tierTemplates.find((template) => template.label === '3 tiers')!;
    const draft = applyTemplate(draftFromTiers(saved), three);
    expect(names(draft)).toEqual(['Amei', 'Gostei', 'Não gostei']);
    expect(draft.map((tier) => tier.id)).toEqual([1, 2, 3]);
    expect(draft.every((tier) => tier.color === null)).toBe(true);
    expect(scaleIssues(draft)).toEqual([]);
    for (const template of tierTemplates)
      expect(scaleIssues(applyTemplate([], template))).toEqual([]);
  });
});
