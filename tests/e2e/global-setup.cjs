const { createServer, listen } = require('./static-server.cjs');

module.exports = async function globalSetup() {
  const server = createServer();
  await listen(server, 4173);
  return async () => new Promise(resolve => server.close(resolve));
};
