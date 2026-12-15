import { describe, expect, it } from 'vitest';
import {
  countMentions,
  insertMention,
  mentionQuery,
  splitMentions,
  toStored,
} from '@/lib/mentions';

const ana = { id: 3, name: 'Ana', username: null, avatar: null };
const anaLima = { id: 4, name: 'Ana Lima', username: null, avatar: null };

describe('marcações em comentários', () => {
  it('troca os nomes escolhidos pelo código, o nome mais longo primeiro', () => {
    expect(toStored('@Ana Lima e @Ana, vejam', [ana, anaLima])).toBe('<@4> e <@3>, vejam');
    expect(toStored('@Bruno não foi escolhido', [ana])).toBe('@Bruno não foi escolhido');
    expect(countMentions('@Ana @Ana @Ana Lima', [ana, anaLima])).toBe(2);
  });

  it('mostra quem pode ser visto e esconde o resto', () => {
    expect(splitMentions('Oi <@3>, e <@9>!', [ana])).toEqual([
      { type: 'text', text: 'Oi ' },
      { type: 'person', person: ana },
      { type: 'text', text: ', e ' },
      { type: 'unknown' },
      { type: 'text', text: '!' },
    ]);
    expect(splitMentions('sem marcação')).toEqual([{ type: 'text', text: 'sem marcação' }]);
  });

  it('acha o "@algo" sendo digitado e põe o nome no lugar', () => {
    expect(mentionQuery('Olha @Jú', 8)).toEqual({ start: 5, query: 'Jú' });
    expect(mentionQuery('@', 1)).toEqual({ start: 0, query: '' });
    expect(mentionQuery('email@site', 10)).toBeNull();
    expect(mentionQuery('@Ana Lima ', 10)).toBeNull();
    expect(insertMention('Olha @Jú!', 5, 8, { name: 'Júlia Ferraz' })).toEqual({
      text: 'Olha @Júlia Ferraz !',
      caret: 19,
    });
  });
});
