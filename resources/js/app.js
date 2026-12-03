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

/*
 * El service worker va en la raíz para que su alcance cubra /ruta: uno
 * servido desde /build solo controlaría /build. Sin él, el repartidor
 * que abre la app sin señal recibe la página de error del navegador.
 */
if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {
            // Sin service worker la app sigue funcionando con señal; lo
            // que se pierde es poder abrirla sin ella.
        })
    })
}
