import { mount } from '@vue/test-utils';
import { defineComponent, ref, nextTick } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { AxiosError } from 'axios';
import AppButton from '../src/components/ui/AppButton.vue';
import AppInput from '../src/components/ui/AppInput.vue';
import AppSelect from '../src/components/ui/AppSelect.vue';
import FormField from '../src/components/ui/FormField.vue';
import AsyncState from '../src/components/ui/AsyncState.vue';
import AppTabs from '../src/components/ui/AppTabs.vue';

describe('shared controls', () => {
  it('preserves submit semantics and disables repeated actions while loading', async () => {
    const button = mount(AppButton, {
      props: { type: 'submit', loading: true },
      slots: { default: 'Salvar' },
    });
    expect(button.attributes('type')).toBe('submit');
    expect(button.attributes('aria-busy')).toBe('true');
    await button.trigger('click');
    expect(button.emitted('click')).toBeUndefined();
  });

  it('preserves numeric values and empty drafts instead of writing zero', async () => {
    const form = mount(
      defineComponent({
        components: { AppInput },
        setup: () => ({ score: ref<number | string | null>(null) }),
        template:
          '<AppInput v-model.number="score" type="number" /><output>{{ typeof score }}:{{ score }}</output>',
      }),
    );
    await form.get('input').setValue('9.8');
    expect(form.get('output').text()).toBe('number:9.8');
    await form.get('input').setValue('');
    expect(form.get('output').text()).toBe('string:');
  });

  it('preserves null and real numeric status IDs through select options', async () => {
    const form = mount(
      defineComponent({
        components: { AppSelect },
        setup: () => ({ status: ref<number | null>(null) }),
        template:
          '<AppSelect v-model="status"><option :value="null">Sem status</option><option :value="73">Watching</option></AppSelect><output>{{ typeof status }}:{{ status }}</output>',
      }),
    );
    await form.get('select').setValue('73');
    expect(form.get('output').text()).toBe('number:73');
    (form.get('select').element as HTMLSelectElement).selectedIndex = 0;
    await form.get('select').trigger('change');
    expect(form.get('output').text()).toBe('object:');
  });

  it('associates labels, hints and API validation errors with a unique control', () => {
    const error = new AxiosError('validation');
    error.response = {
      status: 422,
      data: { errors: { name: ['Informe seu nome.'] } },
    } as AxiosError['response'];
    const form = mount(
      defineComponent({
        components: { FormField, AppInput },
        setup: () => ({ error }),
        template:
          '<FormField label="Nome" name="name" hint="Nome de exibição" :error="error" v-slot="{ control }"><AppInput v-bind="control" /></FormField>',
      }),
    );
    const input = form.get('input');
    expect(form.get('label').attributes('for')).toBe(input.attributes('id'));
    expect(input.attributes('aria-invalid')).toBe('true');
    for (const id of input.attributes('aria-describedby')!.split(' '))
      expect(form.find(`[id="${id}"]`).exists()).toBe(true);
    expect(form.get('[role="alert"]').text()).toBe('Informe seu nome.');
  });

  it('moves and activates tabs with arrow keys, skipping disabled tabs', async () => {
    const tabs = mount(AppTabs, {
      props: { label: 'Biblioteca' },
      slots: {
        default:
          '<button role="tab">Obras</button><button role="tab" disabled>Indisponível</button><button role="tab">Reviews</button>',
      },
      attachTo: document.body,
    });
    const buttons = tabs.findAll('button');
    buttons[0]!.element.focus();
    await buttons[0]!.trigger('keydown', { key: 'ArrowRight' });
    expect(document.activeElement).toBe(buttons[2]!.element);
    await buttons[2]!.trigger('keydown', { key: 'Home' });
    expect(document.activeElement).toBe(buttons[0]!.element);
    tabs.unmount();
  });
});

it('blocks manual retries until the server Retry-After expires', async () => {
  vi.useFakeTimers();
  const error = new AxiosError('Rate limited', undefined, undefined, undefined, {
    status: 429,
    headers: { 'retry-after': '2' },
  } as never);
  const wrapper = mount(AsyncState, { props: { error } });
  try {
    expect(wrapper.get('button').element.disabled).toBe(true);
    await wrapper.get('button').trigger('click');
    expect(wrapper.emitted('retry')).toBeUndefined();
    await vi.advanceTimersByTimeAsync(2000);
    await nextTick();
    expect(wrapper.get('button').element.disabled).toBe(false);
    await wrapper.get('button').trigger('click');
    expect(wrapper.emitted('retry')).toHaveLength(1);
  } finally {
    wrapper.unmount();
    vi.useRealTimers();
  }
});
