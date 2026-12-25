import { createKeyspace } from './keyspace.js';
import { connectInspector } from './inspector.js';
import { connectValueDialog } from './value-dialog.js';

const keyspace = createKeyspace();
connectInspector(keyspace);
connectValueDialog();
keyspace.refresh();
