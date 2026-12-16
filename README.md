# WorkFlow AI development environment

Windows project folder: `C:\projects\workflow-ai`.

## Start

```powershell
docker compose up --build
```

The first startup creates a Laravel 13 application in `backend/` and installs frontend npm packages. Stop with `Ctrl+C`; run `docker compose down` to stop containers. Database data is kept in a named volume.

## Services

- Frontend: http://localhost:5173
- Laravel API: http://localhost:8000/api/health
- MySQL: localhost:3306 (database `workflow_ai`, user `workflow`)

The frontend health check calls `/api/health` through the Vite proxy. Local default database credentials are for development only. Keep `.env` files and real credentials out of Git.
