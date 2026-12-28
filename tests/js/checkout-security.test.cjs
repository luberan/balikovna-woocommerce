const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('checkout-block.js: store selectors return stable values, so the picker re-renders only on changes', () => {
  const selectors = [];
  let plugin;
  const rates = [{ package_id: 0, shipping_rates: [{ rate_id: 'balikovna:1', selected: true }] }];
  const store = { getShippingRates: () => rates, getCartData: () => ({ extensions: {} }) };
  const element = {
    createElement: (type, props, ...children) => ({ type, props, children }),
    Fragment: 'fragment',
    useState: (initial) => [initial, () => {}],
    useEffect: () => {},
    useMemo: (factory) => factory(),
  };
  const useSelect = (selector) => { selectors.push(selector); return selector(() => store); };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../assets/js/checkout-block.js'), 'utf8'), {
    window: { addEventListener: () => {} },
    document: {},
    wp: { element, plugins: { registerPlugin: (name, settings) => { plugin = settings; } }, data: { useSelect } },
    wc: {
      blocksCheckout: { ExperimentalOrderShippingPackages: 'slot' },
      wcSettings: { getSetting: () => ({ services: { balikovna: { label: 'Balíkovna' } }, i18n: { choose: 'Vybrat' } }) },
    },
  });
  const picker = plugin.render().children[0].type();
  assert.equal(picker.children[0].length, 1);
  assert.equal(selectors.length, 2);
  for (const selector of selectors) assert.equal(selector(() => store), selector(() => store));
});

for (const script of ['checkout.js', 'checkout-block.js']) {
  test(`${script}: ignored messages never leak payloads into debug logs`, () => {
    const listeners = {};
    const logs = [];
    const config = { debug: true, selected: [], services: {}, i18n: {} };
    const sandbox = {
      window: { addEventListener: (event, callback) => { listeners[event] = callback; } },
      document: {},
      console: { log: (...args) => { logs.push(args); } },
      jQuery: () => {},
      wp: { element: {}, plugins: { registerPlugin: () => {} }, data: {} },
      wc: { blocksCheckout: {}, wcSettings: { getSetting: (name) => (name === 'balikovna-wc_data' ? config : null) } },
      BalikovnaWC: config,
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../assets/js', script), 'utf8'), sandbox);
    listeners.message({ origin: 'https://untrusted.example', data: { phone: '+420700000001', message: 'pickerResult', point: { id: 'B10000', name: 'private' } } });
    assert.deepEqual(logs, []);
  });
}