const { loadApp } = require('./load');
const app = loadApp();
console.log('loaded', typeof app.ctx.rpc);
