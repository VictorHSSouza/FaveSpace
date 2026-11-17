import { useStatusesQuery } from './queries';
import * as api from './api';
import { computed, reactive, ref, watch } from 'vue';
import type { ListEntry, SeasonEntry } from './types';
import { listForm, listPatch, createListBody, rebaseDraft, numberOrNull } from './form';
import { statusOf } from '../../lib/http';
import { invalidateAfter } from '../../lib/query';
import { useAction } from '../../lib/action';

import { useOwnProfile, requireAudience } from '../profiles/privacy';

export interface ListEditorProps {
  entry?: ListEntry;
  season?: SeasonEntry;
  franchiseId?: number;
}
export interface ListEditorEvents {
  (event: 'saved', entry: ListEntry | SeasonEntry): void;
  (event: 'cancel'): void;
}

export function useListEditor(props: Readonly<ListEditorProps>, emit: ListEditorEvents) {
  const target = ref<ListEntry | SeasonEntry | undefined>(props.season ?? props.entry);
  const ownProfile = useOwnProfile();
  const initial = ref(listForm(target.value, props.entry));
  const form = reactive({ ...initial.value });
  const reviewAudienceChosen = ref(false),
    historyAudienceChosen = ref(false);
  watch(
    () => form.visibility,
    (value) => {
      if (!initial.value.review && !reviewAudienceChosen.value) form.review_visibility = value;
      if (!target.value && !historyAudienceChosen.value) form.history_visibility = value;
    },
  );
  const currentId = () => target.value?.reviews?.find((item) => item.is_current)?.id ?? null;
  const { busy, error, remaining, run } = useAction();
  const conflict = ref(false),
    reloaded = ref(false);
  const statuses = useStatusesQuery();
  const completed = computed(
    () => statuses.data.value?.find((item) => item.status === 'Completed')?.id,
  );
  async function save() {
    if (conflict.value) return;
    const success = await run(async () => {
      await requireAudience(
        () => ownProfile.refetch(),
        [form.visibility, form.review_visibility, form.history_visibility],
      );
      const selectedCompleted =
        completed.value != null && numberOrNull(form.status_id) === completed.value;
      if (
        !props.season &&
        selectedCompleted &&
        (!target.value || numberOrNull(form.status_id) !== initial.value.status_id) &&
        !form.review.trim() &&
        !initial.value.review.trim()
      )
        throw new Error('Escreva uma review para concluir esta franquia.');
      const body = target.value
        ? listPatch(initial.value, form, currentId(), Boolean(props.season))
        : createListBody(props.franchiseId!, initial.value, form);
      if (target.value && !Object.keys(body).length) {
        emit('cancel');
        return;
      }
      const result = await api.saveList(
        target.value ? props.entry!.id : undefined,
        props.season?.id,
        body,
      );
      await invalidateAfter('listUpdated');
      emit('saved', result.data);
    });
    if (!success && statusOf(error.value) === 409) {
      conflict.value = true;
      reloaded.value = false;
    }
  }
  async function reload() {
    await run(async () => {
      const latest = await api.getList(props.entry!.id);
      const next = props.season
        ? latest.seasons?.find((item) => item.id === props.season!.id)
        : latest;
      if (!next) throw new Error('Esta entrada não está mais disponível.');
      const baseline = listForm(next, latest);
      Object.assign(form, rebaseDraft(initial.value, form, baseline));
      initial.value = baseline;
      target.value = next;
      conflict.value = false;
      reloaded.value = true;
    });
  }

  return {
    target,
    initial,
    form,
    reviewAudienceChosen,
    historyAudienceChosen,
    busy,
    error,
    remaining,
    conflict,
    reloaded,
    statuses,
    completed,
    save,
    reload,
  };
}
