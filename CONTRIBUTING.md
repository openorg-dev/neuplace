# Contributing to Neuplace

Thank you for contributing to Neuplace!

## Workflow

1. Fork the repository and create a branch from `main` (`feature/<topic>` or `fix/<topic>`).
2. Make your changes and add or update tests where applicable.
3. Format PHP code with Laravel Pint:

   ```bash
   ./vendor/bin/pint
   ```

4. Run the test suite before opening a pull request:

   ```bash
   ./vendor/bin/pest
   bash tests/ce-updater/run.sh
   ```

5. Open a pull request against `main`. CI runs `.github/workflows/tests.yml` and `.github/workflows/lint.yml` on every pull request.

See [Development Setup](docs/development.md) for local environment instructions.

## Security Issues

Please do not report security vulnerabilities in public issues or pull requests. Follow the instructions in [SECURITY.md](SECURITY.md).

## License

By contributing, you agree that your contributions will be licensed under the [AGPL-3.0](LICENSE) license.
