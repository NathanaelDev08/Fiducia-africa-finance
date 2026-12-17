# Constitution

- Preserve existing company isolation and module permissions.
- Use database transactions for operations spanning multiple modules.
- Prevent duplicate side effects with source references and unique effective constraints.
- Return business errors to the UI and log technical failures.
- Keep backward compatibility for existing rows and routes.
- Do not deploy or alter production data as part of implementation.
