/** Notificações no aparelho: o que o navegador permite e o cadastro dele, sem falar com a API. */

/**
 * Situação deste navegador:
 * - `ready`: dá para ativar;
 * - `denied`: a pessoa bloqueou o site nas permissões do navegador;
 * - `install`: iPhone ou iPad fora do aplicativo instalado;
 * - `insecure`: endereço sem HTTPS;
 * - `unsupported`: o navegador não tem notificações.
 */
export type PushSupport = 'ready' | 'denied' | 'install' | 'insecure' | 'unsupported';

export function pushSupport(device: {
  secure: boolean;
  supported: boolean;
  ios: boolean;
  installed: boolean;
  permission?: NotificationPermission;
}): PushSupport {
  if (!device.secure) return 'insecure';
  // No iPhone, as notificações só existem dentro do aplicativo instalado.
  if (!device.supported) return device.ios && !device.installed ? 'install' : 'unsupported';
  return device.permission === 'denied' ? 'denied' : 'ready';
}

/** Nome para reconhecer o aparelho na lista: "Chrome no Android". */
export function deviceName(agent: string, touchPoints = 0) {
  const ipad = agent.includes('Macintosh') && touchPoints > 1;
  const system = /iPhone/.test(agent)
    ? 'iPhone'
    : /iPad/.test(agent) || ipad
      ? 'iPad'
      : /Android/.test(agent)
        ? 'Android'
        : /Windows/.test(agent)
          ? 'Windows'
          : /Macintosh/.test(agent)
            ? 'Mac'
            : /CrOS/.test(agent)
              ? 'ChromeOS'
              : /Linux/.test(agent)
                ? 'Linux'
                : '';
  // A ordem importa: Edge, Opera e Samsung também se dizem Chrome, e o Chrome se diz Safari.
  const browser = /Edg/.test(agent)
    ? 'Edge'
    : /OPR|Opera/.test(agent)
      ? 'Opera'
      : /SamsungBrowser/.test(agent)
        ? 'Samsung Internet'
        : /Firefox|FxiOS/.test(agent)
          ? 'Firefox'
          : /Chrome|CriOS/.test(agent)
            ? 'Chrome'
            : /Safari/.test(agent)
              ? 'Safari'
              : 'Navegador';
  return system ? `${browser} no ${system}` : browser;
}

/** Chave pública do servidor, do texto para os bytes que o navegador pede. */
export function keyBytes(key: string) {
  const text = atob(key.replace(/-/g, '+').replace(/_/g, '/'));
  const bytes = new Uint8Array(text.length);
  for (let i = 0; i < text.length; i++) bytes[i] = text.charCodeAt(i);
  return bytes;
}

/** SHA-256 do endereço, igual ao `fingerprint` da API: acha este aparelho na lista. */
export async function fingerprint(endpoint: string) {
  const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(endpoint));
  return [...new Uint8Array(hash)].map((byte) => byte.toString(16).padStart(2, '0')).join('');
}

export const pushAvailable = () =>
  'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

/** Cadastro atual do navegador, ou null. Nunca espera por um service worker que não existe. */
export async function currentSubscription() {
  if (!pushAvailable()) return null;
  const registration = await navigator.serviceWorker.getRegistration();
  return (await registration?.pushManager.getSubscription()) ?? null;
}

/** Cadastra o navegador com a chave do servidor, refazendo um cadastro de chave antiga. */
export async function subscribe(key: string) {
  const registration = await navigator.serviceWorker.register('/sw.js');
  await navigator.serviceWorker.ready;
  const wanted = keyBytes(key);
  const existing = await registration.pushManager.getSubscription();
  if (existing) {
    const used = new Uint8Array(existing.options.applicationServerKey ?? new ArrayBuffer(0));
    if (used.length === wanted.length && used.every((byte, i) => byte === wanted[i]))
      return existing;
    await existing.unsubscribe();
  }
  return registration.pushManager.subscribe({
    userVisibleOnly: true,
    applicationServerKey: wanted,
  });
}

/** Fecha notificações ainda na tela do aparelho: todas, ou só as de uma marca. */
export async function closeNotifications(tag?: string) {
  if (!pushAvailable()) return;
  const registration = await navigator.serviceWorker.getRegistration();
  for (const item of (await registration?.getNotifications(tag ? { tag } : {})) ?? []) item.close();
}

/** Número no ícone do aplicativo instalado; sem suporte, não faz nada. */
export function setBadge(count: number) {
  if ('setAppBadge' in navigator) navigator.setAppBadge(count).catch(() => undefined);
}
