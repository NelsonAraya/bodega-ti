import Alpine from 'alpinejs';
import { iniciarGraficos } from './graficos';
import { buscadorSelect } from './buscador-select';

window.Alpine = Alpine;

// Lista desplegable con buscador (<x-buscador-select>)
Alpine.data('buscadorSelect', buscadorSelect);

Alpine.start();

// Gráficos de reportes y del Inicio (solo en páginas que los tienen)
document.addEventListener('DOMContentLoaded', () => iniciarGraficos());
