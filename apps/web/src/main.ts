import { createApp } from 'vue';
import App from './App.vue';
import { router } from './router';
import { initTheme } from './lib/theme';
import './styles/app.css';

initTheme();
createApp(App).use(router).mount('#app');
