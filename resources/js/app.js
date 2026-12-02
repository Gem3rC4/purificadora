import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { usarSesion } from './almacenes/sesion'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)

// El token guardado se reaplica antes de que el router decida a dónde ir.
usarSesion(pinia).iniciar()

app.use(router)
app.mount('#app')
