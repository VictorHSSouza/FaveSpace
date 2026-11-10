import { createApp } from 'vue';
import { VueQueryPlugin } from '@tanstack/vue-query';
import App from './app/App.vue';
import { router } from './app/router';
import { queryClient } from './lib/query';
import './styles/main.css';
createApp(App).use(VueQueryPlugin, { queryClient }).use(router).mount('#app');
