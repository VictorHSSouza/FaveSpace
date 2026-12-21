import { describe, expect, it } from 'vitest';
import { translateValidation } from '@/lib/http';
import { normalizeUsername, validUsername } from '@/lib/username';

describe('nome de usuário', () => {
  it('guarda em minúsculas e sem o @', () => {
    expect(normalizeUsername(' @Ana_Lima ')).toBe('ana_lima');
  });

  it.each(['ana', 'ana_lima', 'a1_', 'a'.repeat(20)])('aceita %s', (name) => {
    expect(validUsername(name)).toBe(true);
  });

  it.each(['an', '123', '___', 'joão', 'ana-lima', 'ana lima', 'a'.repeat(21)])(
    'recusa %s',
    (name) => {
      expect(validUsername(name)).toBe(false);
    },
  );

  it('traduz as respostas da API', () => {
    expect(translateValidation('The username has already been taken.')).toBe(
      'Este nome já está em uso.',
    );
    expect(translateValidation('The email has already been taken.')).toBe(
      'Este e-mail já tem conta no FaveSpace.',
    );
    expect(translateValidation('The name has already been taken.')).toBe(
      'Este valor já está em uso.',
    );
    expect(
      translateValidation('The username can be changed again on 2027-01-15T15:00:00.000000Z.'),
    ).toBe('Você poderá escolher outro nome em 15 de janeiro de 2027.');
  });
});
