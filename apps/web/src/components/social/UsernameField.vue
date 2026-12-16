<script setup lang="ts">
import { computed, onScopeDispose, ref, watch } from 'vue';
import { usernameApi } from '@/api';
import {
  USERNAME_HINT,
  USERNAME_MAX,
  normalizeUsername,
  usernameReasons,
  validUsername,
} from '@/lib/username';
import FormField from '@/components/ui/FormField.vue';

const props = defineProps<{
  id: string;
  /** Erros do envio, da API. */
  errors?: string[];
  /** Envio em andamento. */
  submitting?: boolean;
  /** Nome atual: não precisa ser consultado. */
  current?: string | null;
}>();
const model = defineModel<string>({ required: true });

const status = ref<'idle' | 'checking' | 'available' | 'problem'>('idle');
const problem = ref('');
/** O erro do envio vale só para o nome enviado, mesmo se chegar depois de a pessoa digitar outro. */
const submitted = ref<string>();
watch(
  () => props.submitting,
  (submitting) => {
    if (submitting) submitted.value = model.value;
  },
  { flush: 'sync' },
);
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
function stop() {
  clearTimeout(timer);
  controller?.abort();
}
onScopeDispose(stop);

/** Espera a pausa na digitação. Se a consulta falhar, não diz nada: quem decide é o envio. */
watch(
  model,
  (value) => {
    stop();
    problem.value = '';
    status.value = 'idle';
    if (!value || value === props.current) return;
    timer = setTimeout(async () => {
      if (!validUsername(value)) {
        problem.value = usernameReasons.invalid;
        status.value = 'problem';
        return;
      }
      const current = (controller = new AbortController());
      status.value = 'checking';
      try {
        const { available, reason } = await usernameApi.availability(value, current.signal);
        if (current.signal.aborted) return;
        status.value = available ? 'available' : 'problem';
        problem.value = available || !reason ? '' : usernameReasons[reason];
      } catch {
        if (!current.signal.aborted) status.value = 'idle';
      }
    }, 400);
  },
  { immediate: true },
);

const shownErrors = computed(() =>
  props.errors?.length && submitted.value === model.value
    ? props.errors
    : problem.value
      ? [problem.value]
      : undefined,
);
function type(event: Event) {
  const input = event.target as HTMLInputElement;
  model.value = normalizeUsername(input.value);
  // O valor guardado pode não mudar (um "@" digitado): a caixa precisa mostrar o mesmo.
  if (input.value !== model.value) input.value = model.value;
}
</script>

<!-- Nome de usuário com "@" na frente e aviso de disponível ou em uso enquanto digita. -->
<template>
  <FormField label="Nome de usuário" :for="id" :errors="shownErrors">
    <div class="relative">
      <span
        class="pointer-events-none absolute inset-y-0 start-3 grid place-items-center text-muted"
        aria-hidden="true"
        >@</span
      >
      <input
        :id="id"
        :value="model"
        class="field ps-8"
        autocomplete="off"
        autocapitalize="none"
        spellcheck="false"
        :maxlength="USERNAME_MAX + 1"
        :aria-invalid="shownErrors ? true : undefined"
        :aria-describedby="`${id}-status`"
        required
        @input="type"
      />
    </div>
    <template #after>
      <p
        v-show="!shownErrors"
        :id="`${id}-status`"
        class="text-xs"
        :class="status === 'available' ? 'font-semibold text-accent' : 'text-muted'"
        aria-live="polite"
      >
        {{
          status === 'available'
            ? 'Disponível.'
            : status === 'checking'
              ? 'Verificando…'
              : USERNAME_HINT
        }}
      </p>
    </template>
  </FormField>
</template>
