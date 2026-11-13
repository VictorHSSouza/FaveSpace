import { createApp } from 'vue'; import { VueQueryPlugin } from '@tanstack/vue-query'; import App from './app/App.vue'; import { router } from './app/router'; import { queryClient } from './lib/query'; import { initTheme } from './lib/theme'; import './styles/main.css';
initTheme(); createApp(App).use(VueQueryPlugin, { queryClient }).use(router).mount('#app');
