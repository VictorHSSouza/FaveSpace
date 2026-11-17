import * as api from './api';
import { reactive, ref } from 'vue';
import type { Report } from './types';

import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { notify } from '../../lib/feedback';

export function useModerationActions() {
  const { busy, error, run } = useAction();
  const selected = ref<Report>(),
    decision = reactive({ status: 'resolved', action: 'none', reason: '' });
  const account = reactive({ id: '', suspended: 'true', reason: '' });
  async function resolve() {
    await run(async () => {
      await api.resolveReport(selected.value!.id, {
        ...decision,
        action: decision.status === 'dismissed' ? 'none' : decision.action,
        reason: decision.reason.trim(),
      });
      selected.value = undefined;
      decision.reason = '';
      await resetSocialCache();
      notify('Decisão registrada.');
    });
  }
  async function suspend() {
    await run(async () => {
      await api.suspendAccount(Number(account.id), {
        suspended: account.suspended === 'true',
        reason: account.reason.trim(),
      });
      account.reason = '';
      await resetSocialCache();
      notify('Estado da conta atualizado e auditado.');
    });
  }

  return { busy, error, selected, decision, account, resolve, suspend };
}
