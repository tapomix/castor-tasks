# Node/NPM Tasks

NPM command wrapper that executes in Docker containers.

**Namespace:** `tapomix-node`

## Overview

This task provides a convenient way to execute NPM commands inside your Docker Node container.

The NPM command is executed in the Node service, **whether its container is started or not**:

- running: `docker compose exec`, in the container
- stopped or not created yet: `docker compose run --rm`, in a one-off container

The first `npm install` of a project therefore works before `castor start`, even when the container needs
`node_modules` to start. If it was started too early and crashes in a loop, run `castor stop` first: it is seen as
running between two restarts.

## Available Tasks

### `npm` - Execute NPM Command

Execute any NPM command in the Node Docker container.

**Aliases:** `tapomix-node:npm`, `npm`

**Usage:**

```bash
castor npm <arguments...>

# Examples
castor npm install
castor npm run build
castor npm install --save-dev tailwindcss
```

**How it works:**

The task passes all arguments directly to NPM inside the container:

```bash
# castor npm install
# becomes:
docker compose exec node npm install     # the service is running
docker compose run --rm node npm install # otherwise
```

---

## Configuration

### Node Service Name

By default, NPM commands execute in the `node` service. Override this in `.castor/.env.castor`:

```bash
# Use custom Node service name
APP_SERVICE_NODE=nodejs
# or
APP_SERVICE_NODE=frontend
```

A project with its own default context can set it there instead:

```php
// .castor/castor.php
return Tapomix\Castor\default_context()->withData(['DOCKER.SERVICES.NODE' => 'frontend']);
```

A one-off container does not publish the ports of the service: start it first for a dev server (`castor npm run dev`).

### Context Variables Used

| Variable | Default | Description |
| -------- | ------- | ----------- |
| `DOCKER.SERVICES.NODE` | `node` | Node service name in docker-compose |

---
