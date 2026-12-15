import { createApp } from 'vue';
import App from './App.vue';
import { router } from './router';
import { initTheme } from './lib/theme';
import { initInstall } from './composables/useInstall';
import './styles/app.css';

initTheme();
initInstall();
createApp(App).use(router).mount('#app');
