import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { usarSesion } from './almacenes/sesion'
import { usarSincronizacion } from './almacenes/sincronizacion'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)

// El token guardado se reaplica antes de que el router decida a dónde ir.
usarSesion(pinia).iniciar()

// La cola empieza a escuchar la señal desde el primer momento: lo que
// quedó sin mandar ayer sale en cuanto haya cobertura.
usarSincronizacion(pinia).escuchar()

app.use(router)
app.mount('#app')
