import { createRouter, createWebHistory } from 'vue-router'
import { fetchMe, isAuthenticated } from './auth/session'
import AlertDetailView from './views/AlertDetailView.vue'
import AlertsListView from './views/AlertsListView.vue'
import HomeView from './views/HomeView.vue'
import LoginView from './views/LoginView.vue'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
    { path: '/', name: 'home', component: HomeView },
    { path: '/alerts', name: 'alerts', component: AlertsListView },
    { path: '/alerts/:id', name: 'alert-detail', component: AlertDetailView },
  ],
})

router.beforeEach(async (to) => {
  if (!isAuthenticated()) {
    await fetchMe()
  }

  if (!to.meta.public && !isAuthenticated()) {
    return { name: 'login' }
  }

  if (to.name === 'login' && isAuthenticated()) {
    return { name: 'home' }
  }

  return true
})
