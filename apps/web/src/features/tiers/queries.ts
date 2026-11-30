import { useQuery } from '@tanstack/vue-query';
import type { Ref } from 'vue';
import type { TierCategory } from './types';
import * as api from './api';
export const useTierScale = (category: Ref<TierCategory>) =>
  useQuery({
    queryKey: ['tiers', category],
    queryFn: ({ signal }) => api.getScale(category.value, signal),
  });
export const useTierItems = (category: Ref<TierCategory>) =>
  useQuery({
    queryKey: ['tier-items', category],
    queryFn: ({ signal }) => api.getTierItems(category.value, signal),
  });
