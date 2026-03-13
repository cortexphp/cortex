---
name: Cortex JSON Schema
description: Documentation and capabilities reference for Cortex JSON Schema PHP package.
---

## Capabilities

Cortex JSON Schema enables agents to build, validate, and manage JSON schemas programmatically in PHP. Agents can create complex validation rules using a fluent API, generate schemas from existing PHP code, validate data against schemas with detailed error messages, and export schemas to standard JSON Schema format. The library supports multiple JSON Schema versions with automatic feature validation and provides comprehensive tools for API validation, configuration management, and data integrity.

## Skills

### Schema Building with Fluent API
- Build schemas using intuitive fluent interface: `Schema::object('name')->properties(...)`
- Create string schemas with validation: `Schema::string('email')->format(SchemaFormat::Email)->required()`
- Build integer/number schemas with constraints: `Schema::integer('age')->minimum(18)->maximum(150)`
- Create boolean schemas: `Schema::boolean('active')->default(true)`
- Build array schemas with item validation: `Schema::array('tags')->items(Schema::string())->minItems(1)->maxItems(5)->uniqueItems(true)`
- Create union types for multiple allowed types: `Schema::union([SchemaType::String, SchemaType::Integer], 'id')`
- Define null schemas: `Schema::null('field')`

### Data Type Validation
- String validation with patterns, lengths, and formats
- Number/integer validation with min/max, multipleOf constraints
- Array validation with item schemas, tuple validation, contains validation
- Object validation with properties, pattern properties, additional properties control
- Boolean validation with default values
- Union types allowing multiple data types

### String Format Validation
- Email format: `SchemaFormat::Email`
- URI/URL formats: `SchemaFormat::Uri`, `SchemaFormat::UriReference`, `SchemaFormat::UriTemplate`
- Hostname formats: `SchemaFormat::Hostname`, `SchemaFormat::IdnHostname`
- IP address formats: `SchemaFormat::Ipv4`, `SchemaFormat::Ipv6`
- Date/time formats: `SchemaFormat::Date`, `SchemaFormat::Time`, `SchemaFormat::DateTime`
- UUID format: `SchemaFormat::Uuid` (Draft 2019-09+)
- Duration format: `SchemaFormat::Duration` (ISO 8601, Draft 2019-09+)
- JSON Pointer formats: `SchemaFormat::JsonPointer`, `SchemaFormat::RelativeJsonPointer`
- Internationalized formats: `SchemaFormat::IdnEmail`, `SchemaFormat::Iri`, `SchemaFormat::IriReference`

### Conditional Validation
- If/then/else logic: `->if(condition)->then(schema)->else(schema)`
- AllOf composition: All schemas must match
- AnyOf composition: At least one schema must match
- OneOf composition: Exactly one schema must match
- Not condition: Schema must not match
- Dependent schemas: Property-dependent validation rules
- Nested conditional validation for complex business logic

### Code Generation
- Generate schemas from PHP classes: `Schema::fromClass(UserClass::class)`
- Generate from closures/functions: `Schema::fromClosure($function)`
- Generate from backed enums: `Schema::fromEnum(StatusEnum::class)`
- Import from JSON Schema: `Schema::fromJson($jsonString)`
- Extract property types, descriptions, and deprecation status from docblocks
- Automatic enum constraint generation from backed enums

### Schema Composition & Reuse
- Define reusable components: `->addDefinition('address', Schema::object(...))`
- Reference definitions: `->ref('#/$defs/address')`
- Create modular schema structures
- Support for complex nested schemas
- Automatic $defs generation in JSON output

### Pattern-Based Properties
- Validate properties by name pattern: `->patternProperties(['^env_' => Schema::string()])`
- Multiple pattern properties in single schema
- Combine with regular properties and additional properties
- Use regex patterns for flexible property validation

### Advanced Property Control
- Required properties: `->required()`
- Default values: `->default(value)`
- Read-only properties: `->readOnly()`
- Write-only properties: `->writeOnly()`
- Deprecated properties: `->deprecated()`
- Additional properties control: `->additionalProperties(false)`
- Unevaluated properties validation (Draft 2019-09+)

### Data Validation
- Quick boolean validation: `$schema->isValid($data)` returns true/false
- Detailed validation with exceptions: `$schema->validate($data)` throws SchemaException
- Detailed error messages on validation failure
- Version-aware feature validation with helpful error messages

### Schema Import & Export
- Import from JSON Schema strings: `Schema::fromJson($jsonString)`
- Export to JSON: `$schema->toJson(JSON_PRETTY_PRINT)`
- Export to array: `$schema->toArray()`
- Automatic version detection from JSON Schema
- Support for Draft-07, Draft 2019-09, and Draft 2020-12

### Version Management
- Multi-version support: Draft-07, Draft 2019-09, Draft 2020-12
- Set default version: `Schema::setDefaultVersion(SchemaVersion::Draft_2019_09)`
- Specify version per schema: `Schema::object('name', SchemaVersion::Draft_2019_09)`
- Automatic feature validation for version compatibility
- Version-specific features with error handling

## Workflows

### Building a Complete User Registration Schema
1. Create object schema: `$schema = Schema::object('user')`
2. Add string properties with validation: `->properties(Schema::string('email')->format(SchemaFormat::Email)->required())`
3. Add numeric properties with constraints: `Schema::integer('age')->minimum(18)->maximum(150)`
4. Add conditional logic for business users: `->if(type='business')->then(require company_name)`
5. Validate user data: `$schema->isValid($userData)`
6. Export to JSON: `$schema->toJson(JSON_PRETTY_PRINT)`

### Creating Reusable Schema Components
1. Define base types: `->addDefinition('address', Schema::object()->properties(...))`
2. Define domain objects: `->addDefinition('customer', Schema::object()->properties(...))`
3. Reference definitions throughout: `Schema::object('billing_address')->ref('#/$defs/address')`
4. Build complex schemas from components
5. Export complete schema with all definitions

### Validating API Requests
1. Generate schema from closure: `Schema::fromClosure($apiFunction)`
2. Extract parameter types and descriptions automatically
3. Add validation rules programmatically: `->minLength(2)->pattern('^[a-z]+$')`
4. Validate incoming request data: `$schema->isValid($requestData)`
5. Return detailed errors on validation failure

### Generating Schemas from Existing Code
1. Create PHP class with docblocks: `class User { /** @var string */ public string $name; }`
2. Generate schema: `$schema = Schema::fromClass(User::class)`
3. Add validation rules: `$schema->properties(Schema::string('name')->minLength(2))`
4. Use for API documentation and validation
5. Export to JSON for client-side validation

### Handling Complex Conditional Validation
1. Define base properties: `->properties(Schema::string('payment_method'), Schema::string('card_number'))`
2. Add oneOf for mutually exclusive options: `->oneOf(creditCardSchema, bankTransferSchema, cryptoSchema)`
3. Each option validates specific required fields
4. Validate payment data against schema
5. Ensure only one payment method is valid

## Integration

Cortex JSON Schema integrates with:
- **PHP 8.3+**: Built with modern PHP features and strict typing
- **JSON Schema Standard**: Generates valid JSON Schema Draft-07, Draft 2019-09, and Draft 2020-12
- **MCP (Model Context Protocol)**: Available as MCP server at `https://docs.cortexphp.com/mcp` for AI assistants (Cursor, Claude Desktop, VS Code Cline)
- **API Frameworks**: Validate request/response data in any PHP API framework
- **Configuration Management**: Validate application configuration files
- **Form Validation**: Generate validation rules for frontend forms
- **Database Validation**: Validate data before persistence
- **External Tools**: Export schemas for use with other JSON Schema validators

## Context

### JSON Schema Versions
- **Draft-07**: Basic features, widely supported
- **Draft 2019-09**: Adds $defs, unevaluatedProperties, deprecated, UUID, Duration formats
- **Draft 2020-12**: Latest version, default in Cortex, includes all modern features

### Key Concepts
- **Fluent API**: Method chaining for readable schema building
- **Type Safety**: PHP 8.3+ strict typing prevents runtime errors
- **Composition**: Build complex schemas from simple, reusable components
- **Validation**: Two modes - quick boolean checks or detailed error reporting
- **Code Generation**: Extract schemas from existing PHP code via reflection

### Common Use Cases
- API request/response validation
- Configuration file validation
- Form validation (backend and frontend)
- Data migration and transformation
- API documentation generation
- Payment processing validation
- User profile management
- Dynamic form generation
- State machine validation
- Enum-based validation for status codes and options

### Best Practices
- Use docblocks with @var and @param annotations for code generation
- Leverage backed enums for clear validation constraints
- Define reusable components with addDefinition() for maintainability
- Use conditional validation (if/then/else) for complex business logic
- Combine pattern properties with additionalProperties for flexible schemas
- Specify schema versions explicitly for version-specific features
- Use format validation for common data types (email, URI, date, etc.)
- Apply validation rules programmatically after code generation

---

> For additional documentation and navigation, see: https://docs.cortexphp.com/llms.txt
