import { computed, ref } from 'vue';
import { pushApi } from '@/api';
import type { PushSettings } from '@/api/types';
import {
  closeNotifications,
  currentSubscription,
  deviceName,
  fingerprint,
  pushAvailable,
  pushSupport,
  setBadge,
  subscribe,
} from '@/lib/push';
import { isIos, useInstall } from './useInstall';

/** De quem é o cadastro deste navegador, para não avisar uma conta com os avisos de outra. */
const OWNER = 'favespace.push.owner';

const owner = {
  get: () => {
    try {
      return Number(localStorage.getItem(OWNER)) || null;
    } catch {
      return null;
    }
  },
  set: (userId: number | null) => {
    try {
      if (userId) localStorage.setItem(OWNER, String(userId));
      else localStorage.removeItem(OWNER);
    } catch {
      /* armazenamento indisponível */
    }
  },
};

/** Esquece o cadastro do navegador; o endereço antigo deixa de receber na hora. */
async function forget() {
  owner.set(null);
  await (await currentSubscription())?.unsubscribe();
}

/**
 * Ao abrir o site com uma conta: se o cadastro do navegador é de outra, ele é desfeito. A pessoa
 * nova ativa se quiser.
 */
export async function checkPushOwner(userId: number) {
  try {
    const subscription = await currentSubscription();
    if (!subscription || owner.get() === userId) return;
    await forget();
    await closeNotifications();
  } catch {
    /* sem acesso ao cadastro: nada a desfazer */
  }
}

/** Endereço deste aparelho, para a API esquecê-lo ao sair da conta. */
export async function devicePushEndpoint() {
  try {
    return (await currentSubscription())?.endpoint;
  } catch {
    return undefined;
  }
}

/** Ao sair da conta: nada dela continua chegando nem na tela do aparelho. */
export async function clearPush() {
  setBadge(0);
  const work = closeNotifications()
    .then(forget)
    .catch(() => undefined); // a API já esqueceu o aparelho
  // Desfazer o cadastro fala com o serviço do navegador: sair não fica esperando por ele.
  await Promise.race([work, new Promise((resolve) => setTimeout(resolve, 2000))]);
}

/** Notificações deste aparelho e da conta, para a tela de configurações. */
export function usePush() {
  const { installed } = useInstall();
  const settings = ref<PushSettings | null>(null);
  const mine = ref<string | null>(null);
  const permission = ref(pushAvailable() ? Notification.permission : undefined);

  const support = computed(() =>
    pushSupport({
      secure: window.isSecureContext,
      supported: pushAvailable(),
      ios: isIos(navigator.userAgent, navigator.maxTouchPoints),
      installed: installed.value,
      permission: permission.value,
    }),
  );
  const thisDevice = computed(() =>
    permission.value === 'granted'
      ? (settings.value?.devices.find((device) => device.fingerprint === mine.value) ?? null)
      : null,
  );

  async function load(signal?: AbortSignal) {
    const saved = await pushApi.get(signal);
    const endpoint = await devicePushEndpoint();
    mine.value = endpoint ? await fingerprint(endpoint) : null;
    if (pushAvailable()) permission.value = Notification.permission;
    settings.value = saved;
    return saved;
  }

  /** Só depois de um toque: o navegador exige. `false` se a pessoa não permitiu. */
  async function activate(userId: number) {
    const key = settings.value?.public_key;
    if (!key) return false;
    // Primeiro de tudo: o Safari só aceita o pedido logo após o toque.
    permission.value = await Notification.requestPermission();
    if (permission.value !== 'granted') return false;
    let subscription: PushSubscription;
    try {
      // Numa rede que bloqueia o serviço do navegador, o cadastro nunca responde. O limite é longo
      // porque o Chrome recém-instalado chega a levar meio minuto no primeiro.
      subscription = await Promise.race([
        subscribe(key),
        new Promise<never>((_, reject) => setTimeout(() => reject(new Error()), 90_000)),
      ]);
    } catch {
      throw new Error(
        'O navegador não conseguiu ativar as notificações. Veja se elas estão permitidas nas configurações dele, ou tente em outra rede.',
      );
    }
    owner.set(userId);
    await pushApi.addDevice(
      subscription.toJSON(),
      deviceName(navigator.userAgent, navigator.maxTouchPoints),
    );
    await load();
    return true;
  }

  async function remove(deviceId: number) {
    const current = thisDevice.value?.id === deviceId;
    await pushApi.removeDevice(deviceId);
    if (current) await forget().catch(() => undefined);
    await load();
  }

  return { settings, support, thisDevice, load, activate, remove };
}
