const { test: base, expect } = require('playwright/test');
const { monitorRuntime, expectNoRuntimeErrors } = require('./helpers.cjs');

const test = base.extend({
  auditRuntime: [async ({ page }, use) => {
    const errors = monitorRuntime(page);
    await use(errors);
    expectNoRuntimeErrors(errors, false);
  }, { auto: true }]
});

module.exports = { test, expect };
