import { ThermalPrinter, PrinterTypes } from 'node-thermal-printer';
import { config } from './config.js';
import { log } from './logger.js';

const LINE_WIDTH = 48;

const SECTION_LABELS = {
  produce: 'PRODUCE',
  meat_seafood: 'MEAT & SEAFOOD',
  dairy: 'DAIRY',
  pantry: 'PANTRY',
  spices: 'SPICES',
  other: 'OTHER',
};

function createPrinter() {
  return new ThermalPrinter({
    type: PrinterTypes.EPSON,
    interface: `tcp://${config.printerIp}:${config.printerPort}`,
    width: LINE_WIDTH,
    options: { timeout: 5000 },
  });
}

function separator(printer, char = '-') {
  printer.println(char.repeat(LINE_WIDTH));
}

function wrapText(text, indent = 0) {
  const available = LINE_WIDTH - indent;
  const words = text.split(' ');
  const lines = [];
  let current = '';
  const prefix = ' '.repeat(indent);

  for (const word of words) {
    if (current && (current + ' ' + word).length > available) {
      lines.push(prefix + current);
      current = word;
    } else {
      current = current ? current + ' ' + word : word;
    }
  }

  if (current) {
    lines.push(prefix + current);
  }

  return lines;
}

function printHeader(printer, title, sourceUrl = null) {
  printer.alignCenter();
  printer.setTextQuadArea();
  printer.bold(true);

  for (const line of wrapText(title, 0)) {
    printer.println(line);
  }

  printer.setTextNormal();
  printer.bold(false);

  if (sourceUrl) {
    const url = sourceUrl.replace(/^https?:\/\//, '').slice(0, LINE_WIDTH);
    printer.println(url);
  }

  printer.alignLeft();
  printer.newLine();
}

function printSectionTitle(printer, title) {
  separator(printer, '=');
  printer.alignCenter();
  printer.bold(true);
  printer.println(title);
  printer.bold(false);
  printer.alignLeft();
  separator(printer, '=');
}

function renderShoppingList(printer, recipe) {
  printHeader(printer, recipe.title, recipe.source_url);
  printSectionTitle(printer, 'SHOPPING LIST');

  const shoppingList = recipe.shopping_list || {};

  for (const [category, items] of Object.entries(shoppingList)) {
    if (!items || items.length === 0) continue;

    printer.newLine();
    separator(printer, '-');

    const label = SECTION_LABELS[category] || category.toUpperCase();
    printer.bold(true);
    printer.println(label);
    printer.bold(false);

    for (const item of items) {
      const quantity = item.quantity || '';
      const name = item.item || '';
      printer.println(quantity ? `  ${quantity}  ${name}` : `  ${name}`);
    }
  }

  printer.newLine();
  separator(printer, '=');
  printer.newLine();
  printer.newLine();
}

function renderMiseEnPlace(printer, recipe) {
  printHeader(printer, recipe.title);
  printSectionTitle(printer, 'MISE EN PLACE');

  const miseEnPlace = recipe.mise_en_place || [];

  for (const group of miseEnPlace) {
    printer.newLine();
    separator(printer, '-');

    let stepLabel = `STEP ${group.step || '?'}`;
    if (group.label) {
      stepLabel += ` - ${group.label}`;
    }

    printer.bold(true);
    for (const line of wrapText(stepLabel)) {
      printer.println(line);
    }
    printer.bold(false);

    // Dry ingredients first
    for (const item of group.dry || []) {
      const prep = item.prep ? ` (${item.prep})` : '';
      printer.println(`  ${item.quantity || ''}  ${item.ingredient || ''}${prep}`);
    }

    // Visual separator between dry and wet
    if ((group.dry || []).length > 0 && (group.wet || []).length > 0) {
      printer.println('  ...');
    }

    // Wet ingredients
    for (const item of group.wet || []) {
      const prep = item.prep ? ` (${item.prep})` : '';
      printer.println(`  ${item.quantity || ''}  ${item.ingredient || ''}${prep}`);
    }
  }

  printer.newLine();
  separator(printer, '=');
  printer.newLine();
  printer.newLine();
}

function renderCookingSteps(printer, recipe) {
  printHeader(printer, recipe.title);
  printSectionTitle(printer, 'COOKING STEPS');

  const steps = recipe.cooking_steps || [];

  for (const step of steps) {
    printer.newLine();

    printer.bold(true);
    printer.println(`${step.step || '?'}.`);
    printer.bold(false);

    for (const line of wrapText(step.instruction || '', 3)) {
      printer.println(line);
    }
  }

  printer.newLine();
  separator(printer, '=');
  printer.newLine();
  printer.newLine();
}

/**
 * Print a recipe job. Sends ESC/POS commands to the printer via TCP.
 *
 * @param {object} recipe - Recipe data from the API
 * @param {string} section - 'all', 'shopping_list', 'mise_en_place', 'cooking_steps'
 */
export async function printJob(recipe, section) {
  const printer = createPrinter();

  if (section === 'all') {
    renderShoppingList(printer, recipe);
    printer.cut();

    renderMiseEnPlace(printer, recipe);
    printer.cut();

    renderCookingSteps(printer, recipe);
    printer.cut();
  } else {
    switch (section) {
      case 'shopping_list':
        renderShoppingList(printer, recipe);
        break;
      case 'mise_en_place':
        renderMiseEnPlace(printer, recipe);
        break;
      case 'cooking_steps':
        renderCookingSteps(printer, recipe);
        break;
      default:
        throw new Error(`Unknown section: ${section}`);
    }
    printer.cut();
  }

  await printer.execute();
  log(`Printed ${section === 'all' ? '3 sections' : section} for: ${recipe.title}`);
}
