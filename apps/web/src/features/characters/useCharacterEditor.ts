import { reactive, ref } from 'vue';
import type { CharacterEntry } from './types';
import { characterForm, characterPatch, characterCreateBody } from './form';
import * as api from './api';
import { changed } from '../../lib/query';
import { statusOf } from '../../lib/http';
import { useAction } from '../../lib/action';
import { useOwnProfile, requireAudience } from '../profiles/privacy';
export function useCharacterEditor(
  props: { characterId: number; name: string; entry?: CharacterEntry },
  saved: () => void,
) {
  const baseline = ref(characterForm(props.entry));
  const form = reactive({ ...baseline.value });
  const target = ref(props.entry);
  const conflict = ref(false),
    reloaded = ref(false);
  const profile = useOwnProfile();
  const { busy, error, remaining, run } = useAction();
  async function save() {
    if (conflict.value) return;
    const success = await run(async () => {
      await requireAudience(
        () => profile.refetch(),
        [form.visibility, form.review_visibility, form.history_visibility],
      );
      const body = target.value
        ? characterPatch(
            baseline.value,
            form,
            target.value.reviews?.find((item) => item.is_current)?.id ?? null,
          )
        : characterCreateBody(props.characterId, baseline.value, form);
      if (target.value && !Object.keys(body).length) {
        saved();
        return;
      }
      await api.saveCharacterEntry(target.value?.id, body);
      await changed(
        'character-lists',
        'feed',
        'history',
        'review',
        'profile',
        'tiers',
        'tier-items',
      );
      saved();
    });
    if (!success && statusOf(error.value) === 409) {
      conflict.value = true;
      reloaded.value = false;
    }
  }
  async function reload() {
    await run(async () => {
      const next = await api.getOwnCharacterEntry(props.characterId, props.name);
      if (!next) throw new Error('Esta entrada não está mais disponível.');
      const latest = characterForm(next);
      const edits = characterPatch(baseline.value, form, null);
      Object.assign(form, latest);
      for (const key of Object.keys(latest) as (keyof typeof latest)[])
        if (key in edits) Object.assign(form, { [key]: edits[key] });
      baseline.value = latest;
      target.value = next;
      conflict.value = false;
      reloaded.value = true;
    });
  }
  return { form, busy, error, remaining, conflict, reloaded, save, reload };
}
