import './bootstrap';

import Alpine from 'alpinejs';
import { initTheme, registerThemeToggle } from './theme';
import { registerFocusHelpers } from './focus';
import { registerMaps } from './maps';
import { registerMenuCounts } from './menu-counts';
import { registerVisits } from './visits';
import { registerOrders } from './orders';
import { registerConsignments } from './consignments';
import { registerFitAboveNav, registerFillViewport } from './fit-above-nav';
import { registerNumberInputs } from './number-input';
import { registerPhotoStamp } from './photo-stamp';

initTheme();
registerPhotoStamp();

window.Alpine = Alpine;

registerThemeToggle(Alpine);
registerFocusHelpers(Alpine);
registerMaps(Alpine);
registerMenuCounts(Alpine);
registerVisits(Alpine);
registerOrders(Alpine);
registerConsignments(Alpine);
registerFitAboveNav(Alpine);
registerFillViewport(Alpine);
registerNumberInputs(Alpine);

Alpine.start();
