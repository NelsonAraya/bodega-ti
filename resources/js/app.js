import Alpine from 'alpinejs';
import { iniciarGraficos } from './graficos';
import { buscadorSelect } from './buscador-select';
import { iniciarConfirmaciones } from './confirmar';
import { firmaActa } from './firma-acta';
import 'sweetalert2/dist/sweetalert2.min.css';

window.Alpine = Alpine;

// Lista desplegable con buscador (<x-buscador-select>)
Alpine.data('buscadorSelect', buscadorSelect);

// Firma del acta de entrega desde el celular
Alpine.data('firmaActa', firmaActa);

Alpine.start();

// Ventanas de confirmación (data-confirmar en formularios o botones)
iniciarConfirmaciones();

// Gráficos de reportes y del Inicio (solo en páginas que los tienen)
document.addEventListener('DOMContentLoaded', () => iniciarGraficos());
