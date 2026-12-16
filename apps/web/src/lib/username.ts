/** Nome de usuário: as mesmas regras da API (App\Services\Usernames). */
export const USERNAME_MAX = 20;
export const USERNAME_HINT = 'De 3 a 20 letras sem acento, números ou _.';

/** Como o nome fica guardado: minúsculas, sem o @ que a pessoa às vezes digita. */
export const normalizeUsername = (value: string) => value.trim().replace(/^@+/, '').toLowerCase();

/** Só o formato; nomes reservados e em uso dependem da API. */
export const validUsername = (value: string) => /^(?=.*[a-z])[a-z0-9_]{3,20}$/.test(value);

export const usernameReasons = {
  invalid: USERNAME_HINT,
  reserved: 'Este nome é reservado. Escolha outro.',
  taken: 'Este nome já está em uso.',
} as const;
export type UsernameReason = keyof typeof usernameReasons;
