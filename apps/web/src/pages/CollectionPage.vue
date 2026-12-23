<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { collectionApi } from '@/api';
import type {
  CollectionCard,
  CollectionComment,
  CollectionItem,
  Franchise,
  Character,
} from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useConfirm } from '@/composables/useConfirm';
import { useToast } from '@/composables/useToast';
import { audiences, formatDate, originTitle, plural, timeAgo, workTitle } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { animeRoute, characterRoute } from '@/lib/library';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import IconButton from '@/components/ui/IconButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';
import FranchisePicker from '@/components/anime/FranchisePicker.vue';
import CollectionFormDialog from '@/components/collection/CollectionFormDialog.vue';

const props = defineProps<{ id: string }>();
const router = useRouter();
const { confirm } = useConfirm();
const toast = useToast();
const { user, isVerified } = useSession();

const collection = useAsync((signal) => collectionApi.show(Number(props.id), signal), {
  watch: [() => props.id],
});
// Estado local (itens, cabeçalho, seguir), já que useAsync guarda os dados de forma rasa.
const items = ref<CollectionItem[]>([]);
const header = ref<CollectionCard>();
watch(collection.data, (data) => {
  items.value = data?.items ?? [];
  header.value = data;
});
const mine = computed(() => !!header.value?.is_mine);

// Dono: adicionar, anotar, reordenar e tirar itens.
async function add(target: Franchise | Pick<Character, 'id'> | null) {
  if (!target || !header.value) return;
  const body =
    header.value.kind === 'character' ? { character_id: target.id } : { franchise_id: target.id };
  try {
    const item = await collectionApi.addItem(header.value.id, body);
    items.value = [...items.value, item];
    toast.success('Adicionado à coleção.');
  } catch (error) {
    toast.error(errorMessage(error));
  }
}
const editingNote = ref<number>();
const noteDraft = ref('');
function startNote(item: CollectionItem) {
  editingNote.value = item.id;
  noteDraft.value = item.note ?? '';
}
async function saveNote(item: CollectionItem) {
  try {
    const updated = await collectionApi.updateItem(
      Number(props.id),
      item.id,
      noteDraft.value.trim() || null,
    );
    items.value = items.value.map((row) => (row.id === item.id ? updated : row));
    editingNote.value = undefined;
  } catch (error) {
    toast.error(errorMessage(error));
  }
}
async function move(index: number, direction: -1 | 1) {
  const before = items.value;
  const next = [...before];
  [next[index], next[index + direction]] = [next[index + direction]!, next[index]!];
  items.value = next;
  try {
    await collectionApi.reorder(
      Number(props.id),
      next.map((item) => item.id),
    );
  } catch (error) {
    items.value = before;
    toast.error(errorMessage(error));
  }
}
async function removeItem(item: CollectionItem) {
  const before = items.value;
  items.value = before.filter((row) => row.id !== item.id);
  try {
    await collectionApi.removeItem(Number(props.id), item.id);
  } catch (error) {
    items.value = before;
    toast.error(errorMessage(error));
  }
}

// Editar e apagar a coleção.
const editing = ref(false);
function onEdited(saved: CollectionCard) {
  header.value = { ...header.value!, ...saved };
  editing.value = false;
  toast.success('Coleção atualizada.');
}
async function destroy() {
  const ok = await confirm({
    title: 'Apagar coleção?',
    message: 'Não dá para desfazer.',
    action: 'Apagar',
    danger: true,
  });
  if (!ok) return;
  try {
    await collectionApi.remove(Number(props.id));
    toast.info('Coleção apagada.');
    void router.push({ name: 'collections' });
  } catch (error) {
    toast.error(errorMessage(error));
  }
}

// Seguir.
const following = ref(false);
async function toggleFollow() {
  if (!header.value) return;
  const on = !header.value.viewer_follows;
  following.value = true;
  try {
    const result = await collectionApi.follow(header.value.id, on);
    header.value = { ...header.value, viewer_follows: on, followers_count: result.followers_count };
    if (on) toast.success('Você será avisado quando esta coleção ganhar itens novos.');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    following.value = false;
  }
}

// Comentários.
const comments = useAsync((signal) => collectionApi.comments(Number(props.id), 1, signal), {
  watch: [() => props.id],
});
const thread = ref<CollectionComment[]>([]);
watch(comments.data, (page) => (thread.value = page?.data ?? []));
const body = ref('');
const sending = ref(false);
async function send() {
  if (!body.value.trim()) return;
  sending.value = true;
  try {
    thread.value = [
      ...thread.value,
      await collectionApi.comment(Number(props.id), body.value.trim()),
    ];
    body.value = '';
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    sending.value = false;
  }
}
async function deleteComment(comment: CollectionComment) {
  const before = thread.value;
  thread.value = before.filter((row) => row.id !== comment.id);
  try {
    await collectionApi.deleteComment(comment.id);
  } catch (error) {
    thread.value = before;
    toast.error(errorMessage(error));
  }
}
</script>

<template>
  <section class="flex flex-col gap-10 page-x py-8 md:py-10">
    <AsyncState
      page
      :loading="collection.loading.value && !collection.data.value"
      :error="collection.error.value"
      @retry="collection.reload"
    >
      <template v-if="header">
        <header class="flex flex-col gap-4 border-b border-line pb-10">
          <RouterLink
            :to="{ name: 'collections', query: mine ? {} : { aba: 'populares' } }"
            class="tap self-start text-sm text-muted hover:text-accent"
          >
            ← Coleções
          </RouterLink>
          <p class="mt-1 text-xs font-bold tracking-widest text-accent uppercase">
            Coleção de {{ header.kind === 'character' ? 'personagens' : 'animes' }} ·
            {{ plural(items.length, 'item', 'itens') }}
          </p>
          <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">{{ header.title }}</h1>
          <p v-if="header.description" class="max-w-2xl text-lg text-muted">
            {{ header.description }}
          </p>
          <div class="flex flex-wrap items-center gap-x-6 gap-y-3 text-sm">
            <RouterLink
              :to="{ name: 'profile', params: { id: header.owner.id } }"
              class="flex items-center gap-2 rounded-3xl focus-ring"
            >
              <UserAvatar :name="header.owner.name" :src="header.owner.avatar" size="sm" />
              <span class="font-semibold hover:text-accent">{{ header.owner.name }}</span>
            </RouterLink>
            <span class="text-muted">
              {{ plural(header.followers_count, 'seguidor', 'seguidores') }} · atualizada
              {{ timeAgo(header.updated_at) }}
            </span>
            <span v-if="mine" class="rounded-full bg-hover px-2 py-0.5 text-xs text-muted">
              {{ audiences[header.visibility].label }}
            </span>
          </div>
          <div class="flex flex-wrap gap-2">
            <template v-if="mine">
              <BaseButton icon="pencil" variant="outline" size="sm" @click="editing = true">
                Editar
              </BaseButton>
              <BaseButton icon="trash" variant="ghost" size="sm" @click="destroy"
                >Apagar</BaseButton
              >
            </template>
            <BaseButton
              v-else
              :variant="header.viewer_follows ? 'outline' : 'primary'"
              icon="heart"
              size="sm"
              :loading="following"
              :disabled="!isVerified"
              @click="toggleFollow"
            >
              {{ header.viewer_follows ? 'Seguindo' : 'Seguir coleção' }}
            </BaseButton>
          </div>
        </header>

        <!-- Adicionar (dono) -->
        <div v-if="mine" class="max-w-md">
          <CharacterPicker
            v-if="header.kind === 'character'"
            id="collection-add"
            :model-value="null"
            label="Adicionar personagem"
            @update:model-value="add"
          />
          <FranchisePicker v-else id="collection-add" label="Adicionar anime" @pick="add" />
        </div>

        <!-- Itens -->
        <p v-if="!items.length" class="text-muted">
          {{
            mine
              ? 'Sua coleção está vazia. Busque acima para adicionar o primeiro item.'
              : 'Esta coleção ainda está vazia.'
          }}
        </p>
        <ol v-else class="grid gap-4 md:grid-cols-2">
          <li v-for="(item, index) in items" :key="item.id" class="flex gap-4 card p-3">
            <span class="w-6 shrink-0 pt-1 text-center text-lg font-black text-muted tabular-nums">
              {{ index + 1 }}
            </span>
            <RouterLink
              :to="
                item.character ? characterRoute(item.character.id) : animeRoute(item.franchise!.id)
              "
              class="shrink-0 rounded-md focus-ring"
              tabindex="-1"
            >
              <CoverImage
                :src="item.character?.image ?? item.franchise?.image"
                :alt="item.character?.name ?? workTitle(item.franchise!)"
                class="aspect-2/3 w-20 rounded-md text-xs"
              />
            </RouterLink>
            <div class="flex min-w-0 flex-1 flex-col gap-1">
              <RouterLink
                :to="
                  item.character
                    ? characterRoute(item.character.id)
                    : animeRoute(item.franchise!.id)
                "
                class="tap leading-snug font-bold hover:text-accent"
              >
                {{ item.character?.name ?? workTitle(item.franchise!) }}
              </RouterLink>
              <p
                v-if="item.character && originTitle(item.character)"
                class="truncate text-xs text-muted"
              >
                {{ originTitle(item.character) }}
              </p>
              <form
                v-if="editingNote === item.id"
                class="mt-1 flex flex-col gap-2"
                @submit.prevent="saveNote(item)"
              >
                <textarea
                  v-model="noteDraft"
                  rows="2"
                  maxlength="280"
                  class="rounded-lg border-2 border-line bg-canvas p-2 text-sm focus-ring"
                  placeholder="Por que está na lista?"
                />
                <div class="flex gap-2">
                  <BaseButton type="submit" size="sm">Salvar</BaseButton>
                  <BaseButton size="sm" variant="ghost" @click="editingNote = undefined"
                    >Cancelar</BaseButton
                  >
                </div>
              </form>
              <p
                v-else-if="item.note"
                class="border-s-2 border-brand-strong ps-3 font-serif text-sm"
              >
                {{ item.note }}
              </p>
              <div
                v-if="mine && editingNote !== item.id"
                class="mt-auto flex items-center gap-1 pt-1"
              >
                <button
                  type="button"
                  class="tap text-xs whitespace-nowrap text-muted hover:text-ink"
                  @click="startNote(item)"
                >
                  {{ item.note ? 'Editar nota' : 'Adicionar nota' }}
                </button>
                <span class="flex-1" />
                <IconButton
                  icon="chevronUp"
                  :label="`Subir ${index + 1}º`"
                  class="[&_svg]:size-4"
                  :disabled="index === 0"
                  @click="move(index, -1)"
                />
                <IconButton
                  icon="chevronDown"
                  :label="`Descer ${index + 1}º`"
                  class="[&_svg]:size-4"
                  :disabled="index === items.length - 1"
                  @click="move(index, 1)"
                />
                <IconButton
                  icon="trash"
                  label="Tirar da coleção"
                  class="text-muted [&_svg]:size-4"
                  @click="removeItem(item)"
                />
              </div>
            </div>
          </li>
        </ol>

        <!-- Comentários -->
        <section class="flex max-w-3xl flex-col gap-4 border-t border-line pt-10">
          <h2 class="text-lg font-bold md:text-xl">Comentários</h2>
          <p v-if="!thread.length && !comments.loading.value" class="text-muted">
            Ninguém comentou ainda.
          </p>
          <ul class="flex flex-col gap-4">
            <li v-for="comment in thread" :key="comment.id" class="flex gap-3">
              <UserAvatar :name="comment.user.name" :src="comment.user.avatar" size="sm" />
              <div class="min-w-0 flex-1">
                <p class="text-sm">
                  <RouterLink
                    :to="{ name: 'profile', params: { id: comment.user.id } }"
                    class="font-bold hover:underline"
                  >
                    {{ comment.user.name }}
                  </RouterLink>
                  <span
                    class="text-muted before:mx-1.5 before:content-['·']"
                    :title="formatDate(comment.created_at, 'long')"
                  >
                    {{ timeAgo(comment.created_at) }}
                  </span>
                </p>
                <p class="mt-1 text-sm leading-relaxed whitespace-pre-line">{{ comment.body }}</p>
                <button
                  v-if="comment.user.id === user?.id || mine"
                  type="button"
                  class="mt-1 text-xs text-muted hover:text-red-600"
                  @click="deleteComment(comment)"
                >
                  Excluir
                </button>
              </div>
            </li>
          </ul>
          <form v-if="isVerified" class="flex flex-col gap-2" @submit.prevent="send">
            <label for="collection-comment" class="sr-only">Seu comentário</label>
            <textarea
              id="collection-comment"
              v-model="body"
              rows="2"
              maxlength="1000"
              class="rounded-lg border-2 border-line bg-canvas p-3 text-sm focus-ring"
              placeholder="O que você achou da lista?"
            />
            <BaseButton
              type="submit"
              size="sm"
              class="self-end"
              :loading="sending"
              :disabled="!body.trim()"
            >
              Comentar
            </BaseButton>
          </form>
        </section>

        <CollectionFormDialog
          :open="editing"
          :collection="header"
          @close="editing = false"
          @saved="onEdited"
        />
      </template>
    </AsyncState>
  </section>
</template>
