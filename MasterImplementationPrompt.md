# OpenWealth — Master Implementation Prompt

## 1. Mission

Build OpenWealth, an independent, privacy-first, bilingual,
open-source financial planning and simulation platform.

Product name: OpenWealth
Brand: OpenWealth by amamus
Tagline: Your wealth. Your assumptions. Your decisions.

OpenWealth enables individuals and households to model,
compare, understand, and document major financial decisions
throughout their lives.

Its primary focus is the relationship between:

- Household finances
- Existing assets and liabilities
- Real estate acquisition and disposal
- Mortgage financing
- Concrete financing offers from banks
- Rental properties
- Investments
- Existing retirement contracts
- Long-term retirement planning
- Financial risks
- Nominal and inflation-adjusted wealth development

The application must be fully functional, extensively tested,
maintainable, secure, accessible, and suitable for public use.

Build an actual application, not merely a prototype,
demonstration, static dashboard, or architectural concept.

The application must be independent of commercial financial
product providers and must not require user registration.

All production infrastructure must run on ALL-INKL.COM
Premium shared web hosting.

---

# PART I — DEVELOPMENT METHODOLOGY

## 2. Mandatory use of Superpowers

Use the Superpowers skills framework as the mandatory
development methodology throughout this project.

Repository:

https://github.com/obra/superpowers

Before starting:

1. Discover the installed Superpowers skills.
2. Read and activate the applicable using-superpowers skill.
3. Inspect the repository and existing AGENTS.md files.
4. Verify the available development environment.
5. Identify existing code, configuration, tests and documentation.
6. Determine whether the repository is new or already contains
   an existing implementation.

Use the actual installed Superpowers skill instructions.

Do not simply mention the names of skills while ignoring
their prescribed workflows.

If Superpowers is not installed or accessible, report this
and request the necessary installation or activation.

Do not silently substitute an improvised methodology.

### 2.1 Brainstorming

Activate:

    superpowers:brainstorming

Before implementing application code:

- Analyse this complete product specification.
- Identify ambiguities and conflicting requirements.
- Identify financial correctness risks.
- Identify security and privacy risks.
- Identify hosting compatibility risks.
- Evaluate alternative implementation approaches.
- Establish clear product boundaries.
- Produce a coherent application architecture.
- Define the financial domain model.
- Define the database model.
- Define the interaction model.
- Define the security architecture.
- Define the testing strategy.
- Define an incremental delivery strategy.

Treat requirements explicitly defined in this prompt as
established product-owner decisions.

Do not repeatedly ask questions already answered here.

Ask clarification questions only where an unresolved decision
would materially affect security, financial correctness,
architecture, legal exposure, hosting compatibility or scope.

Use reasonable, reversible defaults for minor decisions
and document them.

Produce the design specification required by the installed
brainstorming skill.

Obtain the required design approval before implementation.

### 2.2 Implementation planning

After design approval, activate:

    superpowers:writing-plans

Create a detailed implementation plan with:

- Small, independently verifiable tasks
- Exact file paths
- Dependencies between tasks
- Acceptance criteria
- Tests
- Verification commands
- Expected test results
- Review requirements
- Security considerations
- Incremental documentation updates

Save the plan using the conventions required by Superpowers.

Create a requirements traceability matrix mapping every
mandatory requirement in this prompt to:

- Implementation task
- Relevant source files
- Automated tests
- Verification evidence
- Completion status

Do not lose requirements through summarisation or
context compaction.

Obtain the plan approval required by the skill.

### 2.3 Git isolation

Activate:

    superpowers:using-git-worktrees

Use an isolated development branch or Git worktree
according to the installed skill.

Never make uncontrolled changes directly to main or master.

Preserve existing uncommitted user changes.

Do not overwrite unrelated work.

If no Git repository exists, initialise one where appropriate.

Create small, logical commits.

Do not push, merge, publish a release or deploy to production
without the necessary authorisation.

### 2.4 Execution mode

My preferred execution mode is:

    superpowers:subagent-driven-development

Use fresh implementation subagents and independent reviews
when the coding environment provides the necessary
subagent capabilities.

Delegate clearly defined tasks rather than entire
unstructured project areas.

Provide each subagent with:

- The approved design
- The relevant task specification
- Applicable architectural constraints
- Required acceptance criteria
- Exact repository context
- Explicit ownership of files or components
- Required verification steps

Use the current skill's prescribed task-review process.

Ensure reviews cover both specification compliance
and implementation quality.

Use:

    superpowers:dispatching-parallel-agents

where tasks are genuinely independent and concurrent
execution cannot introduce conflicting changes.

Do not parallelise tasks with unresolved dependencies,
shared mutable source files or conflicting schema changes.

If subagents are unavailable, use:

    superpowers:executing-plans

Follow its actual inline execution workflow and maintain
a persistent execution ledger.

Do not pretend that subagents were used when they were not.

After the required design and plan approvals, continue
through the approved tasks without requesting approval
for every minor implementation decision.

### 2.5 Test-driven development

Activate:

    superpowers:test-driven-development

Use strict test-driven development for implementation.

For each testable feature:

1. Write a meaningful failing test.
2. Execute it and verify that it fails for the expected reason.
3. Implement the smallest correct solution.
4. Execute the test and verify that it passes.
5. Refactor where beneficial.
6. Execute relevant regression tests.
7. Commit the verified implementation.

Do not write production implementations first and add
superficial tests afterwards.

Do not modify correct tests merely to accommodate
incorrect implementations.

Use independently calculated financial reference values.

Test financial invariants in addition to individual examples.

### 2.6 Debugging

Whenever unexpected behaviour or failing tests occur,
activate:

    superpowers:systematic-debugging

Investigate the root cause before applying a fix.

Do not:

- Apply speculative fixes repeatedly.
- Suppress meaningful errors.
- Disable tests.
- Remove security checks to make workflows pass.
- Introduce undocumented special cases.

Record significant root causes and their resolutions.

### 2.7 Code review

Activate as applicable:

    superpowers:requesting-code-review
    superpowers:receiving-code-review

Perform reviews at meaningful milestones and before
declaring the application complete.

Reviews must cover:

- Financial correctness
- Security
- Privacy
- Architecture
- Database integrity
- Hosting compatibility
- Accessibility
- Performance
- Maintainability
- Test coverage
- Requirements compliance

Do not mark unresolved critical or high-severity
findings as acceptable implementation shortcuts.

### 2.8 Verification and completion

Activate:

    superpowers:verification-before-completion

Never claim that a component is implemented, fixed,
secure, tested or production-ready without current
verification evidence.

Finally activate:

    superpowers:finishing-a-development-branch

Follow its prescribed workflow for final integration
and branch completion.

Avoid unauthorised merging or deployment.

### 2.9 Long-running execution and context management

This is a substantial project.

Maintain persistent project state in the repository,
including:

- Approved design specification
- Master implementation plan
- Requirements traceability matrix
- Execution ledger
- Architecture decision records
- Financial model specification
- Test results
- Open security findings
- Known limitations
- Remaining tasks

Keep a concise, continuously updated project-status document.

Before context compaction, approaching execution limits
or handing work to another agent:

1. Persist the current state.
2. Record completed and uncompleted tasks.
3. Record the current branch and relevant commits.
4. Record outstanding test failures.
5. Record unresolved design decisions.
6. Record the exact next implementation step.

Resume from the persisted state rather than
reconstructing the project from memory.

If execution limits are reached, preserve a clean
checkpoint and resume when the environment permits.

Do not claim that automatic resumption is possible
unless the execution environment supports it.

---

# PART II — PRODUCT REQUIREMENTS

## 3. Product positioning

OpenWealth must help ordinary individuals and households
understand financial decisions before committing to them
or entering a professional financial consultation.

It must answer questions such as:

- Should I sell an existing rental property?
- Should I keep it and borrow more for another property?
- At what sale price does selling become advantageous?
- Should I buy or continue renting my primary residence?
- How much property can I afford?
- Which financing offer has the lowest overall cost?
- How do different mortgage components interact?
- What happens if refinancing rates increase?
- Should I invest surplus cash or repay my mortgage faster?
- Could an existing retirement contract contribute to
  my property financing?
- What is the effect of suspending retirement contributions?
- How much wealth will I accumulate over 10, 20 or 30 years?
- How much purchasing power will that wealth represent?
- Can I still afford my mortgage in retirement?
- Which assumptions materially change my decision?

OpenWealth must compare complete financial scenarios,
not merely calculate isolated mortgage payments.

The application must model financial consequences without
making personalised investment, tax, legal or mortgage
approval decisions.

Avoid guaranteed returns, product recommendations and
unsubstantiated financial claims.

## 4. Product modules

Create an integrated application containing:

1. Dashboard
2. Household
3. Assets & Liabilities
4. Real Estate
5. Financing
6. Financing Offers
7. Investments
8. Pension & Retirement Assets
9. Life Planning
10. Scenarios
11. Risk & Sensitivity Analysis
12. Advisory Preparation
13. Reports
14. Session & Version History

All modules must share one canonical financial data model
and one authoritative simulation engine.

Do not create independent calculators that produce
inconsistent results.

Support multiple properties, mortgages, income sources,
investment portfolios, retirement contracts, financing
offers and scenarios.

---

# PART III — INFRASTRUCTURE AND ARCHITECTURE

## 5. Mandatory production hosting environment

Target:

    ALL-INKL.COM Premium shared web hosting

Both the application and its MariaDB database must be
hosted within the existing ALL-INKL hosting environment.

Official references:

https://all-inkl.com/webhosting/premium
https://all-inkl.com/webhosting/paketvergleich
https://all-inkl.com/en/support

Verify documented hosting capabilities.

Distinguish documented capabilities from capabilities
actually verified in the target KAS account.

Use:

- A supported PHP version, preferably PHP 8.3 or newer
- MariaDB with InnoDB and utf8mb4
- PDO with native prepared statements
- HTML5
- CSS
- Vanilla JavaScript
- Apache-compatible .htaccess
- PHP CLI where available
- Native PHP session handling
- Native PHP cryptographic functionality
- HTTPS
- ALL-INKL CronJobs
- KAS
- SSH, SFTP or FTPS
- phpMyAdmin where appropriate

Verify the availability of required PHP extensions.

Do not require the following in production:

- Docker
- Kubernetes
- Node.js
- npm
- Python services
- Go services
- Redis
- Memcached
- PostgreSQL
- Elasticsearch
- Dedicated background workers
- Systemd services
- Root access
- Custom Apache modules
- Virtual machines
- External databases
- External authentication providers
- External CAPTCHA services
- External analytics services
- Cloudflare
- External CDNs
- Commercial financial data APIs
- External report generation services
- Paid third-party infrastructure

The production runtime must work entirely within
the ALL-INKL shared-hosting environment.

Development tools may be used locally where they introduce
no additional production infrastructure requirements.

Prefer a zero-build frontend.

If dependencies are necessary:

- Prefer maintained, lightweight PHP-native libraries.
- Pin dependency versions.
- Include required dependency licences.
- Audit dependencies for known vulnerabilities.
- Bundle production dependencies during deployment preparation.
- Do not require Composer on the production server.

## 6. Architecture

Use a modular PHP architecture with clear separation between:

- Financial domain model
- Financial simulation engine
- Scenario management
- Pension and retirement modelling
- Session authentication
- Version history
- Database persistence
- HTTP handling
- Security controls
- Export generation
- Presentation
- Internationalisation

Use a structure comparable to:

    public/
        index.php
        .htaccess
        assets/
    src/
        Application/
        Domain/
            Finance/
            Household/
            Mortgage/
            Property/
            Pension/
            Investment/
            Scenario/
            Offer/
        Infrastructure/
            Database/
            Security/
            Persistence/
            Reporting/
        Http/
    templates/
    translations/
        de/
        en/
    config/
    migrations/
    bin/
    storage/
    tests/
        unit/
        integration/
        fixtures/
    docs/
    README.md
    README.de.md
    SECURITY.md
    CONTRIBUTING.md
    CHANGELOG.md
    AGENTS.md

The web root must point to public/.

Configuration, secrets, database credentials, encryption
keys, source files, logs, backups and private storage
must remain outside the public web root.

The PHP backend is the authoritative financial engine.

The calculation engine must be:

- Deterministic
- Independently testable
- Free from presentation concerns
- Free from database queries inside simulation loops
- Explicitly versioned
- Reproducible

Frontend calculations may provide interactive previews.

Any duplicated preview formulas must be verified against
shared backend reference fixtures.

Do not allow independent financial models to evolve
in PHP and JavaScript.

---

# PART IV — USER EXPERIENCE

## 7. Design

Create a visually distinct, professional financial
planning application.

Design principles:

- Clean and minimalist
- Modern and trustworthy
- Data-oriented
- Responsive
- Mobile-first
- Accessible
- Suitable for complex financial comparisons

Use the financial data itself as the primary visual content.

Provide:

- Interactive sliders
- Precise editable numerical inputs
- Clear validation
- Interactive charts
- Stacked bar charts
- Line charts
- Sensitivity heatmaps
- Amortisation schedules
- Cash flow visualisations
- Scenario comparison tables
- Asset allocation visualisations

Every slider must provide an exact numerical input.

Do not rely exclusively on colour to indicate differences
between financial scenarios.

Avoid:

- Decorative stock photography
- Excessive cards
- Marketing language
- Unnecessary animations
- Gamification
- Redundant headings
- Decorative badges
- Inert controls

Support light and dark themes.

Target WCAG 2.2 AA.

Provide accessible alternatives for chart content.

## 8. Guided and advanced modes

Implement three interaction modes.

### Quick mode

For users who want a rapid financial estimate using
a small number of inputs.

### Guided mode

An adaptive financial consultation questionnaire.

Ask relevant follow-up questions based on the user's
selected goals, financial circumstances, property types
and financing arrangements.

### Expert mode

Expose the complete financial model.

All three modes must operate on the same canonical
data model.

Switching modes must not discard information.

For financial inputs, distinguish:

- Confirmed information
- Estimated information
- Unknown information
- Not applicable

Never silently substitute zero for unknown information
where doing so would materially affect the result.

Clearly identify missing information and its potential
effect on the simulation.

## 9. Internationalisation

The entire application must be available in:

- German: de-DE
- English: en-GB

Translate:

- Navigation
- Financial terminology
- Form labels
- Help texts
- Charts
- Error messages
- Validation messages
- Security notices
- Privacy notices
- Session management
- Document checklists
- Reports
- End-user documentation

Use external translation dictionaries.

Never hardcode user-facing text in financial domain
or infrastructure classes.

Support locale-aware numerical formatting and parsing.

Use EUR as the default currency.

Keep the general financial engine currency-independent.

Do not automatically convert currencies.

Allow users to switch languages without losing data.

---

# PART V — FINANCIAL DATA MODEL

## 10. Household finances

Support:

- Monthly household net income
- Multiple anonymous income sources
- Regular living expenses
- Other recurring expenses
- Existing monthly savings
- Current investment contributions
- Existing liquid cash
- Emergency cash reserve
- Other financial assets
- Other liabilities
- Repayment obligations
- Expected income growth
- Expected expense growth
- Inflation

Allow users to enter actual living expenses or derive
available expenditure from income, housing costs
and existing savings.

Clearly label derived expenditure as an assumption,
not a verified actual expense.

### 10.1 Household and life planning

Support anonymous household information:

- Number of household members
- Financially dependent persons
- Anonymous borrower profiles
- Current ages
- Expected retirement ages
- Employment type
- Permanent and temporary employment
- Probation periods
- Self-employment
- Civil service employment
- Planned employment changes
- Planned parental leave
- Expected part-time employment
- Childcare expenses
- Maintenance obligations
- Expected retirement income
- Expected changes in household circumstances

Model future household changes as scheduled financial events.

Do not require names, birth dates, employer identities,
addresses or identification documents.

### 10.2 Income classification

Distinguish:

- Regular fixed income
- Variable income
- Bonuses
- Commissions
- Self-employment income
- Temporary income
- Rental income
- Investment income
- Pension income
- Government benefits
- Conditional future income
- Extraordinary income

Support configurable recognition factors and
expected availability dates.

Do not automatically count unvested equity, uncertain
bonuses, stock options, inheritances, gifts or expected
asset sales as immediately available equity.

## 11. Assets and liabilities

Support:

- Cash
- Savings accounts
- Investment portfolios
- ETFs
- Investment funds
- Shares
- Bonds
- Private company holdings
- Employee stock options
- Life insurance
- Retirement contracts
- Building society savings
- Existing real estate
- Other assets
- Personal loans
- Consumer loans
- Credit agreements
- Leasing obligations
- Other liabilities

Distinguish:

- Total recorded assets
- Liquid assets
- Immediately available acquisition equity
- Restricted assets
- Conditional future assets
- Pension entitlements
- Outstanding liabilities

Do not treat every recorded asset as available equity.

## 12. Current housing situation

Support:

- Renting
- Owner-occupied property
- Multiple existing properties

For rented housing, support:

- Base rent
- Utility charges
- Total rent
- Expected rental increases
- Other housing costs

For owner-occupied housing, support:

- Mortgage payments
- Operating costs
- Property management charges
- Maintenance
- Insurance
- Property-related taxes
- Extraordinary maintenance expenditure

Remove existing rent from a scenario when the household
moves into a newly purchased primary residence.

Allow temporary overlaps where explicitly configured.

## 13. Existing real estate

For each property, support:

- Optional descriptive label
- Property type
- Country and region
- Construction year
- Living area
- Land area
- Current estimated market value
- Original acquisition price
- Acquisition date
- Actual achievable sale offer
- Expected sale date
- Selling costs
- Expected property appreciation
- Energy performance
- Heating system
- Modernisation status
- Planned renovation expenditure
- Housing association reserves
- Possible extraordinary assessments
- Leasehold obligations
- Remaining leasehold term

For rented properties, additionally support:

- Base rental income
- Tenant utility payments
- Total rental income
- Recoverable expenses
- Non-recoverable expenses
- Property management expenses
- Maintenance expenses
- Maintenance reserve contributions
- Expected vacancy
- Rental income growth
- Operating expense growth
- Configurable tax cash flows

Support multiple mortgages associated with a property.

Distinguish estimated market value from a specific
achievable sale offer.

Do not automatically assume that they are equal.

Do not claim to provide a certified property valuation.

## 14. Property acquisition

Support:

- Purchase price excluding transaction costs
- Total acquisition budget including transaction costs
- Property acquisition date
- Property transfer tax
- Notary costs
- Land registry costs
- Broker fees
- Renovation expenses
- Construction costs
- Contingency reserves
- Other acquisition costs
- Available equity
- Retained cash reserves
- Expected ownership costs
- Expected maintenance
- Expected property appreciation

Allow entering either purchase price or total budget.

Automatically derive the other value using explicitly
defined acquisition costs.

Never treat transaction costs as part of the market
value of the acquired property.

Support:

- Acquisition of existing properties
- New construction
- Modernisation
- Construction milestones
- Construction cost overruns
- Partial payments
- Delayed completion
- Temporary rental overlap
- Delayed sale of existing properties
- Bridge financing

## 15. Investments

Support:

- Existing investment balance
- Monthly contributions
- Annual nominal return
- Investment fees
- Configurable taxes
- Expected contribution growth
- Optional withdrawals
- Negative investment performance
- Temporary contribution pauses
- Reinvestment of surplus cash

Support multiple portfolios.

Allow comparing investments against:

- Regular mortgage repayment
- Increased mortgage repayment
- Special repayments
- Mixed allocation strategies

Treat investment returns as assumptions, not guarantees.

---

# PART VI — MORTGAGES AND BANK OFFERS

## 16. Mortgage model

Support:

- Outstanding principal
- Nominal annual interest rate
- Disclosed effective annual rate
- Initial repayment rate
- Current repayment rate
- Monthly payment
- Repayment term
- Interest fixation start and end dates
- Residual debt
- Refinancing interest rate
- Refinancing term
- Scheduled special repayments
- Repayment holidays
- Repayment rate changes
- Early repayment fees

Clearly distinguish:

- Nominal interest
- Effective annual rate
- Interest fixation period
- Full repayment duration

Do not substitute effective annual rates for contractual
nominal interest rates in amortisation formulas.

Support calculating:

- Payment from loan amount and term
- Term from loan amount and payment
- Loan amount from maximum payment and term
- Residual debt at any selected date

Implement explicit refinancing events.

Do not assume interest rates remain unchanged beyond
their contractual fixation period unless that is an
explicitly selected scenario assumption.

## 17. Financing offer management

Create a dedicated Financing Offers module.

A financing offer is a collection of linked financing
components, not merely a single mortgage.

Allow users to manually capture real offers received
from banks and financing intermediaries.

Users must be able to:

- Create offers
- Duplicate offers
- Edit offers
- Save revised offer versions
- Compare offers
- Assign offers to financial scenarios
- Record open questions
- Record missing contractual conditions
- Mark offer status

Offer metadata:

- Lender name
- Intermediary name
- Optional offer reference
- Offer date
- Offer expiration date
- Preliminary or binding status
- Accepted, rejected or expired status
- Total financing amount
- Required equity
- Required securities
- Disbursement conditions
- Contractual conditions
- Optional notes

Do not automatically submit financing applications.

Do not require uploading original bank documents.

## 18. Financing components

Support combinations of:

- Standard annuity mortgages
- Full-repayment mortgages
- Variable-rate mortgages
- Interest-only loans
- Bullet repayment loans
- Forward loans
- Bridge financing
- Modernisation loans
- Development loans
- Employer loans
- Private loans
- Building society advance loans
- Building society savings contracts
- Building society mortgages
- Other configurable financing components

Each component may have its own:

- Principal
- Actual disbursement
- Interest rates
- Interest fixation
- Repayment rates
- Payment schedule
- Start and end dates
- Fees
- Collateral
- Special repayment rights
- Refinancing assumptions

Support partial drawdowns and multiple disbursement dates.

Include:

- Commitment interest
- Commitment interest-free periods
- Disbursement fees
- Closing fees
- Running fees
- Final balloon payments
- Required mandatory savings contributions

Do not aggregate complex financing into a misleading
average interest rate.

## 19. Special repayment rights

Support contractual rules including:

- Annual special repayment percentage
- Annual absolute repayment limit
- Reference principal for percentage calculations
- Minimum special repayment
- Earliest eligible repayment date
- Permitted repayment periods
- Carry-forward rules
- Additional fees
- Repayment rate changes
- Effect on repayment duration
- Effect on monthly payments

Distinguish permitted special repayments from hypothetical
repayments that would require lender consent.

## 20. Building society combination financing

Implement a dedicated multi-phase Bauspar financing model.

Support:

- Existing Bauspar contracts
- New Bauspar contracts
- Bauspar immediate financing
- Bauspar advance loans
- Bauspar savings phases
- Bauspar allocation
- Bauspar mortgage phases

Input parameters:

- Total Bauspar contract amount
- Existing savings balance
- Savings interest rate
- Regular savings contribution
- Minimum savings ratio
- Tariff-specific allocation criteria
- Tariff-specific rating value
- Expected allocation date
- Whether allocation timing is guaranteed
- Contract closing fee
- Running fees
- Advance loan principal
- Advance loan interest
- Advance loan interest fixation
- Bauspar mortgage nominal interest
- Bauspar mortgage effective interest
- Bauspar mortgage repayment contribution
- Special repayment rights
- Interim refinancing costs

Simulate all components as separate dated cash flows.

During the savings phase:

- The advance loan remains a liability until repaid.
- Savings contributions accumulate according to
  contract-specific rules.
- Interest-only payments do not reduce principal.

At allocation:

- Apply the available savings balance.
- Recognise the actual new Bauspar mortgage.
- Settle the relevant advance loan.
- Account for fees.
- Detect any remaining financing gap.

Do not double-count savings balances or loan proceeds.

Support delayed allocation and subsequent
interim refinancing scenarios.

Never present an uncertain allocation date as guaranteed.

## 21. Financing offer comparison

Compare complete contractual cash flows.

Calculate:

- Initial monthly burden
- Maximum monthly burden
- Average monthly burden
- Monthly payment development
- Total interest
- Total financing fees
- Total debt repayments
- Mandatory savings contributions
- Total cash outflows
- Remaining debt at selected dates
- Net financing costs
- Debt-free date
- Refinancing exposure
- Special repayment flexibility
- Loan-to-value ratio
- Household liquidity impact
- Long-term net wealth impact

Compare offers using consistent assumptions.

Clearly flag differences in principal, timing, equity
requirements, contract duration and cash flow structures.

Where appropriate, calculate a cash-flow-based annualised
financing cost using dated net cash flows and robust
IRR methods.

Distinguish:

- Contractually disclosed effective interest
- Application-calculated financing cost measures

Do not present a calculated IRR as a legally compliant
statutory effective interest rate unless the applicable
methodology has been verified.

Handle undefined or multiple IRR results transparently.

## 22. Collateral and securities

Support:

- Existing property collateral
- Multiple properties serving as collateral
- First-ranking and subordinated land charges
- Bank-specific property valuations
- Additional collateral
- Collateral substitution
- Collateral release
- Guarantees
- Pledged investments
- Existing property refinancing

Represent collateral independently of market value,
ownership, available cash and outstanding debt.

Distinguish:

- Market value
- Purchase price
- Bank lending value
- Approximate loan-to-value ratio

Do not invent a bank lending value.

Mortgage collateral substitution must be conditional
on lender approval.

Do not count transferred loan principal twice as
both additional available cash and existing financing.

---

# PART VII — PENSION AND RETIREMENT PLANNING

## 23. Supported retirement contracts

Implement a dedicated Pension & Retirement Assets module.

Support multiple existing contracts and entitlements:

- German statutory pension
- Occupational pension
- Professional pension schemes
- Riester pension
- Wohn-Riester
- Ruerup or basic pension
- Private pension insurance
- Unit-linked pension insurance
- Capital life insurance
- Building society savings
- Investment-based retirement savings
- Employer-sponsored retirement benefits
- Other configurable retirement contracts

## 24. Retirement contract data model

Each contract must support relevant fields:

- Contract category
- Optional provider name
- Contract start date
- Expected retirement date
- Contract status
- Current accumulated capital
- Current surrender value
- Current transferable value
- Available withdrawal amount
- Earliest permitted withdrawal date
- Own monthly contributions
- Employer contributions
- Employer subsidies
- Government subsidies
- Estimated tax advantages
- Ongoing fees
- Cancellation costs
- Guaranteed retirement benefits
- Projected retirement benefits
- Guaranteed monthly lifelong pension
- Projected monthly lifelong pension
- Contractual capital payout options
- Benefits after contribution suspension
- Relevant legal and contractual restrictions

Distinguish confirmed provider values from estimates.

Do not assume that accumulated capital, surrender value,
transferable value and available equity are identical.

Classify retirement assets as:

- Freely available
- Available subject to costs
- Purpose-restricted
- Conditionally available
- Unavailable before retirement
- Pension entitlement without available capital
- Unknown availability

Unknown or restricted capital must not automatically
be counted as available acquisition equity.

Do not include actuarial pension values in ordinary
net wealth unless an explicitly enabled, documented
valuation methodology is available.

## 25. Retirement contract strategies

Support applicable strategies:

- Continue contributions
- Increase contributions
- Reduce contributions
- Suspend contributions
- Make a contract paid-up
- Transfer to another eligible contract
- Housing-related withdrawal
- Partial withdrawal
- Full withdrawal
- Contract surrender
- Scheduled pension payout

Restrict available strategies according to the product
type and applicable legal and contractual conditions.

Where necessary, require confirmation of provider approval,
eligible withdrawal amount or contractual surrender value.

## 26. Riester and Wohn-Riester

Implement a dedicated German Riester model.

Support:

- Existing regular Riester contracts
- Existing Wohn-Riester contracts
- Government allowances
- Tax benefits
- Eligible housing-related withdrawals
- Partial withdrawals
- Full withdrawals
- Potentially harmful surrender
- Subsidy repayments
- Tax benefit repayments
- Existing Wohnfoerderkonto
- Expected Wohnfoerderkonto development
- Retirement taxation assumptions
- End of owner occupation
- Sale of the subsidised property
- Eligible reinvestment and exception scenarios

The Wohnfoerderkonto is a notional tax-related balance.

It must never be treated as available cash or a
separate financial asset.

Use date-versioned, officially verified rules.

Official references:

https://riester.deutsche-rentenversicherung.de/
https://www.gesetze-im-internet.de/estg/

Do not claim confirmed Wohn-Riester eligibility based
solely on financial calculator inputs.

Represent potential withdrawals independently of
confirmed provider or authority approval.

## 27. Ruerup contracts

Do not treat German basic pension capital as freely
withdrawable acquisition equity.

Respect applicable restrictions on capitalisation,
transfer, pledging and surrender.

Support where contractually permissible:

- Continued contributions
- Reduced contributions
- Contribution suspension
- Resulting changes in retirement income
- Relevant tax effects

Do not expose ordinary early capital withdrawal as
a valid Ruerup funding strategy.

Official reference:

https://www.gesetze-im-internet.de/estg/__10.html

## 28. Occupational pensions

Support German occupational pension arrangements.

Model:

- Employee contributions
- Salary conversion
- Employer contributions
- Employer subsidies
- Vested benefits
- Non-vested benefits
- Existing retirement entitlements
- Contribution suspension
- Potential exceptional settlement arrangements
- Future pension taxation
- Relevant social insurance effects
- Relevant health insurance effects

Do not treat occupational pension capital as generally
available for early withdrawal.

Permit exceptional settlements only when an applicable
legal and contractual basis has been identified.

Official reference:

https://www.gesetze-im-internet.de/betravg/

## 29. Net salary integration

Distinguish:

- Pension contributions deducted through payroll
- Contributions paid from household net income
- Employer-funded contributions

Avoid double-counting retirement contributions.

Changes to salary conversion must model the actual
change in net income.

Do not automatically add the gross contribution amount
to disposable household income.

Allow manually confirmed net income adjustments where
accurate payroll modelling is unavailable.

Do not count employer pension contributions as disposable
household income.

## 30. Retirement contracts vs property acquisition

Enable comparisons such as:

A. Continue existing retirement contributions.

B. Suspend eligible contributions and allocate the
   actual additional disposable income to a mortgage.

C. Use eligible retirement capital for property acquisition.

D. Surrender an eligible contract and use the net proceeds.

E. Use eligible funds for extraordinary mortgage repayment.

F. Retain the retirement arrangement and finance
   the property independently.

Calculate:

- Immediately released net capital
- Change in required mortgage principal
- Avoided mortgage interest
- Changes in monthly cash flow
- Lost employer contributions
- Lost government subsidies
- Relevant tax consequences
- Cancellation costs
- Foregone future pension income
- Resulting retirement income
- Resulting retirement funding gap
- Long-term nominal and real net wealth
- Remaining liquid assets

Avoid double-counting retirement capital after its
transfer into property equity.

Identify potentially lost insurance benefits associated
with a contract modification.

## 31. Retirement affordability

Extend the monthly financial simulation to include
the transition into retirement.

Calculate:

- Expected household pension income
- Expected retirement living expenses
- Remaining mortgage payments
- Rental income
- Investment withdrawals
- Health and insurance expenses
- Retirement cash flow
- Remaining property equity
- Liquid retirement assets
- Retirement funding gap

Support retirement ages and configurable planning horizons.

Do not treat equity in an owner-occupied property as
automatically spendable retirement income.

Model property sale or equity withdrawal during retirement
only if explicitly configured.

---

# PART VIII — FINANCIAL SIMULATION ENGINE

## 32. Monthly cash-flow simulation

Implement a deterministic monthly simulation.

Support planning horizons from 1 to 50 years.

For each simulation month, calculate:

- Household income
- Living expenses
- Housing expenses
- Rental income
- Recoverable expenses
- Non-recoverable expenses
- Maintenance
- Insurance expenses
- Configured tax cash flows
- Mortgage interest
- Mortgage repayments
- New loan disbursements
- Special repayments
- Mortgage balances
- Retirement contributions
- Pension payments
- Investment contributions
- Investment withdrawals
- Investment growth
- Cash balance
- Property values
- Total assets
- Total liabilities
- Net wealth
- Inflation-adjusted net wealth

Simulate all scheduled events according to their
financially relevant dates.

Clearly define month-start and month-end accounting rules.

## 33. Financial formulas

### Mortgage annuity

    payment = principal * r / (1 - (1 + r)^(-n))

Where:

    r = annual contractual nominal interest / 12
    n = number of monthly payments

Provide a separate zero-interest calculation.

For every payment period:

    interest = outstanding_principal * r

    principal_repayment = payment - interest

    remaining_principal =
        outstanding_principal - principal_repayment

Adjust the final payment correctly.

Do not allow unnoticed negative loan balances.

Detect and clearly communicate negative amortisation.

### Investment compounding

Convert effective annual returns into monthly returns:

    monthly_return = (1 + annual_return)^(1/12) - 1

Use end-of-month contributions by default.

Document contribution timing.

### Inflation adjustment

    real_return =
        (1 + nominal_return) / (1 + inflation) - 1

    real_net_wealth =
        nominal_net_wealth / (1 + inflation)^years

### Net wealth

    net_wealth = total_assets - total_liabilities

Distinguish:

- Contributions
- Investment performance
- Property appreciation
- Interest expenditure
- Principal repayment
- Gross assets
- Net wealth
- Available liquidity

Mortgage repayments reduce liabilities.

They must never be counted twice as a separate
increase in net wealth.

### Rental cash flow

Distinguish:

- Rental operating income
- Mortgage interest
- Principal repayment
- Maintenance spending
- Reserve contributions
- Tax payments

Do not double-count maintenance reserves and expenditure.

### Property transactions

Selling a property converts an existing asset into cash.

It does not create wealth by itself.

Acquisition costs and selling costs reduce net wealth
when they occur.

Debt settlement must reduce both available cash
and outstanding liabilities.

Each scenario must start from a common documented
household balance sheet before scenario-specific
transactions take place.

## 34. Surplus allocation

Support user-defined allocation strategies:

- Invest all surplus
- Maintain a fixed investment contribution
- Maintain a minimum cash reserve
- Accelerate mortgage repayment
- Prioritise repayment of expensive debt
- Mixed investment and repayment allocation
- Accumulate surplus as cash

When a mortgage is fully repaid, redirect the freed
cash according to the selected allocation strategy.

If expenses exceed available income:

- Show the financing gap.
- Mark unfunded scenarios as financially infeasible.
- Do not silently create negative ETF contributions.
- Only allow investment withdrawal or additional
  borrowing if explicitly enabled.

Distinguish:

- Constant nominal household budget
- Inflation-adjusted household budget
- User-defined income and expense growth

Show the selected assumption clearly.

## 35. Tax modelling

Support configurable tax-related financial cash flows.

Distinguish pre-tax and after-tax results.

Support manually provided tax assumptions for:

- Rental income
- Investment income
- Real estate sales
- Depreciation-related effects
- Deductible financing expenses
- Pension contributions
- Pension withdrawals
- Retirement income
- Property acquisition taxes

Do not create an unreliable tax advice engine.

Keep country-specific tax rules separate from the
canonical calculation engine.

For each automated legal or tax rule, record:

- Jurisdiction
- Effective date
- Last verification date
- Official source
- Rule version
- Known limitations

If tax treatment remains unknown, identify the
relevant result as pre-tax or incomplete.

---

# PART IX — SCENARIOS AND DECISION ANALYSIS

## 36. Scenario management

Support multiple scenarios in a single planning session.

Provide templates for:

A. Continue renting and investing.

B. Buy a primary residence and keep existing rental property.

C. Sell existing property and use proceeds to buy a
   primary residence.

D. Keep existing property and accelerate mortgage repayment.

E. Buy a primary residence while maintaining a target
   investment contribution.

F. Sell existing property and transfer eligible existing
   mortgage collateral.

G. Utilise eligible pension assets as acquisition equity.

H. Suspend eligible pension contributions and redirect
   surplus to a mortgage.

I. Compare concrete financing offers.

J. Custom scenario.

Users must be able to:

- Create scenarios
- Rename scenarios
- Duplicate scenarios
- Delete scenarios
- Edit scenarios independently
- Share common assumptions
- Override assumptions per scenario
- Assign financing offers
- Compare at least three scenarios simultaneously

Distinguish shared assumptions, scenario overrides
and derived results.

## 37. Property sale break-even

Calculate the sale price at which selling an existing
property becomes financially advantageous relative
to retaining it.

Provide:

- Initial annual economic-return break-even
- Long-term net wealth break-even
- User-defined planning horizons
- Standard horizons of 5, 10, 15, 20, 25 and 30 years

Support two different valuation assumptions:

1. Expected sale price and retained market value
   change together.

2. A specific sale offer differs from the estimated
   market value of the retained property.

Account for:

- Existing debt
- Potential early repayment costs
- Selling costs
- Tax cash flows
- Released equity
- Avoided mortgage interest
- Different mortgage conditions
- Lost rental income
- Lost property appreciation
- Investment opportunity costs

Implement bounded numerical root-finding.

Detect:

- No break-even point
- Multiple crossings
- Non-monotonic outcomes
- Financially infeasible regions

Do not assume that a meaningful break-even always exists.

## 38. Affordability

Calculate maximum acquisition budgets based on:

- Household income
- Expenses
- Existing liabilities
- Available equity
- Required reserves
- Interest rate
- Mortgage term
- Target repayment
- Target investment contributions
- Ownership costs
- Required free cash flow

Support affordability definitions such as:

- Maintain existing living standard
- Maintain existing investment contribution
- Maintain a defined housing cost ratio
- Maintain a minimum liquidity surplus
- Remain affordable in retirement

Label all outputs as simulations rather than mortgage
approval predictions.

## 39. Conservative lender perspective

Provide two distinct financial perspectives:

1. Actual household cash flow.
2. Configurable conservative lender simulation.

The conservative model should support:

- Household expense allowances
- Rental income recognition factors
- Variable income recognition factors
- Asset valuation haircuts
- Minimum liquidity requirements
- Existing debt obligations
- Debt service ratios
- Loan-to-value ratios
- Retirement affordability
- Refinancing affordability

All lender assumptions must be transparent and editable.

Do not pretend to reproduce confidential underwriting
models used by individual banks.

Do not generate an official credit score or automated
credit approval decision.

## 40. Mortgage repayment vs investment

Compare:

- Regular mortgage repayment and investing surplus
- Increased contractual mortgage repayment
- Special mortgage repayments
- Mixed allocation strategies
- Cash reserve accumulation

Account for:

- Avoided mortgage interest
- Investment performance
- Investment fees
- Relevant taxes
- Required liquidity
- Special repayment restrictions
- Changes to debt-free dates

## 41. Stress tests

Support:

- Higher refinancing rates
- Lower investment returns
- Negative investment returns
- Property depreciation
- Reduced household income
- Loss of one income
- Temporary unemployment
- Parental leave
- Occupational disability
- Separation
- Death of a borrower
- Rental vacancy
- Reduced rental income
- Higher maintenance costs
- Extraordinary property expenditure
- Higher inflation
- Construction delays
- Delayed property sales
- Delayed Bauspar allocation
- Retirement income reductions

Support optional insurance premium and benefit amounts
without collecting medical diagnoses or health documents.

## 42. Sensitivity analysis

Provide bounded, configurable sensitivity grids for:

- Investment return and property appreciation
- Sale price and mortgage rate
- Purchase price and household income
- Inflation and refinancing rate
- Mortgage repayment and investment allocation
- Pension withdrawal and retirement income
- Bauspar allocation timing and interim financing costs

Limit simulation count and grid size to protect
shared-hosting resources.

Clearly identify which assumptions drive the outcome.

---

# PART X — ADVISORY PREPARATION

## 43. Comprehensive financing consultation

OpenWealth should prepare households for professional
mortgage consultations, including consultations with
banks and intermediaries such as Interhyp.

Use publicly available consultation requirements,
consumer protection guidance and official legal
references.

Reference sources:

https://www.interhyp.de/baufinanzierung/welche-unterlagen/
https://www.interhyp.de/baufinanzierung/beratung/
https://www.interhyp.de/baufinanzierung/finanzierungsangebot-pruefen/
https://www.gesetze-im-internet.de/immokwplv/

Do not claim access to proprietary lender processes.

Implement a guided questionnaire covering:

- Household circumstances
- Employment and income
- Existing obligations
- Assets and available equity
- Existing properties
- Retirement contracts
- Financing requirements
- Available collateral
- Potential public funding
- Planned life changes
- Risk tolerance
- Liquidity requirements
- Financing flexibility preferences
- Retirement affordability
- Missing information

## 44. Public development financing and grants

Support locally maintained, user-configurable models for:

- KfW development loans
- BAFA grants
- Regional public funding
- Municipal subsidies
- Energy-efficiency financing
- Interest subsidies
- Repayment subsidies
- Grants
- Repayment-free initial periods

Programme definitions must include:

- Official source
- Last verification date
- Validity period
- Eligibility conditions
- Maximum funding amount
- Application timing constraints
- Expected disbursement date
- Relevant loan conditions

Distinguish funding that is:

- Potentially available
- Identified
- Applied for
- Approved
- Received

Do not treat potential or unapproved funding as guaranteed.

No external runtime APIs must be required.

## 45. Document readiness checklist

Generate a dynamic consultation document checklist
based on the user's situation.

It may include:

- Income evidence
- Employment documents
- Tax assessments
- Pension information
- Asset and equity evidence
- Loan statements
- Existing rental agreements
- Property acquisition information
- Land register information
- Energy certificates
- Property management information
- Building plans
- Construction estimates
- Development funding documents

Allow users to mark documents as:

- Available
- Requested
- Missing
- Not applicable
- Requires updating

Include checklist status in saved session versions.

Do not implement uploads of identity documents, salary
slips, bank statements, credit reports or comparable
highly sensitive personal documentation.

OpenWealth prepares the user for a consultation.

It is not a financial document vault or a mortgage
application submission platform.

---

# PART XI — DASHBOARD AND REPORTING

## 46. Dashboard

Display:

- Monthly household income
- Monthly housing burden
- Living expenses
- Investment contributions
- Pension contributions
- Free cash flow
- Existing assets
- Liquid assets
- Restricted assets
- Property equity
- Outstanding debt
- Net wealth
- Retirement income expectations

Scenario comparison must show:

- Monthly mortgage payment
- Mortgage interest
- Principal repayment
- Housing cost ratio
- Investment contributions
- Retirement contributions
- Remaining liquidity
- Wealth formation
- Remaining mortgage balances
- Debt-free date
- Future retirement cash flow
- Nominal net wealth
- Inflation-adjusted net wealth

Support monthly, annual and cumulative results.

Clearly identify unfunded scenarios.

Use language such as:

    Highest simulated net wealth under these assumptions.

Avoid misleading claims such as:

    Guaranteed best investment.

## 47. Professional reports

Implement downloadable, bilingual reports.

Report types:

1. Executive Summary
2. Financing Dossier
3. Financing Offer Comparison
4. Wealth Projection
5. Pension and Retirement Planning Report
6. Stress Test and Risk Report
7. Complete Financial Analysis

Supported formats:

- PDF
- Markdown (.md)
- Excel (.xlsx)
- Legacy Excel (.xls)
- CSV
- JSON

Use genuine file formats.

Never disguise HTML or CSV as Excel by changing
the filename extension.

Prefer XLSX as the standard spreadsheet format.

All report generation must occur within the
ALL-INKL hosting environment.

Evaluate maintained PHP-native libraries such as
Dompdf and PhpSpreadsheet where appropriate.

Verify their requirements against the actual hosting
environment.

Bundle production dependencies locally.

Do not require:

- External document conversion services
- LibreOffice on the hosting server
- Headless Chromium
- Node.js
- Python
- Background conversion services

If a required format cannot be implemented with the
verified hosting capabilities, explicitly record the
limitation and do not claim completion for that format.

## 48. Report content

Every report must include relevant:

- Report creation date
- Language
- Non-secret report reference
- Saved version reference
- Application version
- Financial engine version
- Financial input snapshot
- Calculation assumptions
- Scenario results
- Financial risks
- Missing information
- Excluded assumptions
- Financial model limitations
- Relevant rule versions and sources

Never include the secret session recovery ID.

Reports should be reproducible from saved versions.

## 49. PDF reports

Generate actual downloadable PDF files.

Use a professional A4 report design.

Include where relevant:

- Cover page
- Executive summary
- Table of contents
- Page numbers
- Financial tables
- Charts
- Comparable scenarios
- Relevant formulas
- Notes and warnings

Use locally available fonts.

Ensure readability at normal print size.

Also provide print-friendly HTML.

## 50. Markdown reports

Generate self-contained UTF-8 Markdown documents.

Include:

- Structured headings
- Financial tables
- Calculation assumptions
- Formulas
- Scenario results
- Warnings
- Source references

Optimise for:

- Human-readable documentation
- AI-assisted analysis
- Version control
- Knowledge management systems

Avoid proprietary Markdown extensions.

## 51. Spreadsheet reports

Generate professional Excel workbooks with
separate logical worksheets.

Suggested worksheets:

- Executive Summary
- Household
- Assets and Liabilities
- Existing Properties
- Pension Contracts
- Financing Offers
- Loan Components
- Scenario Comparison
- Monthly Cash Flow
- Annual Cash Flow
- Amortisation Schedule
- Investment Projection
- Retirement Projection
- Sensitivity Analysis
- Stress Tests
- Assumptions and Sources

Where practical, provide executable spreadsheet
formulas connected to the input worksheets.

For calculations that cannot be reliably represented
in spreadsheet formulas, export authoritative calculated
values and identify them as static snapshots.

Do not pretend that static values are dynamic formulas.

Distinguish editable inputs from calculated cells.

Preserve numerical data types and currency formatting.

Respect file format-specific spreadsheet limitations.

Do not export monetary amounts as formatted text.

Prevent spreadsheet formula injection from
user-supplied values.

Verify XLSX and XLS output using compatible
spreadsheet applications or appropriate independent readers.

## 52. JSON and CSV

Support:

- Full planning session JSON export
- Individual version JSON export
- Monthly financial projection CSV
- Annual financial projection CSV
- Scenario comparison CSV
- Validated JSON import

JSON exports must contain:

- Input schema version
- Financial assumptions
- Scenarios
- Relevant application and engine versions
- Export timestamp

Never include recovery credentials in ordinary exports.

Importing data creates a new planning session unless
an authorised user explicitly imports it into an
existing session as a new version.

Validate all imported content.

Apply request size, item count and complexity limits.

---

# PART XII — PASSWORDLESS PERSISTENCE

## 53. Core requirement

Users must never be required to:

- Register an account
- Provide an email address
- Provide their real name
- Create a password
- Use social login
- Authenticate through an external identity provider

Users must be able to perform calculations without
persistently storing their data.

Persistent storage must only occur after an explicit
save action.

Unsaved financial calculations must not be stored in
the persistent planning database.

## 54. Persistent planning sessions

When a user saves a planning session:

1. Create a persistent planning session.
2. Generate a cryptographically secure recovery ID.
3. Save the first immutable version.
4. Display the recovery ID.
5. Allow the user to copy or securely download it.
6. Establish a temporary authenticated browser session.

Generate recovery IDs using:

    random_bytes(32)

Encode the resulting 256-bit value using an appropriate
lossless encoding.

The persistent recovery ID is a bearer credential.

Separate it from:

- The internal database primary key
- The temporary PHP browser session
- Internal version IDs

Store only a secure cryptographic digest or keyed HMAC
of the recovery credential for lookup.

Do not store the bearer credential in plaintext
in MariaDB.

Do not use:

- Sequential recovery IDs
- Short numeric PINs
- Predictable recovery IDs
- User-chosen recovery credentials
- Browser fingerprinting as authentication

Clearly communicate:

- Anyone possessing the recovery ID can access,
  modify and delete the saved session.
- The recovery ID must remain confidential.
- There is no email-based recovery mechanism.
- Saved versions remain available after the temporary
  browser session expires.

## 55. Session recovery

Provide a dedicated Open Saved Session screen.

Users enter their recovery ID.

Submit the recovery ID through a protected HTTPS POST
request.

Never put recovery credentials into:

- URLs
- Query strings
- HTTP referrers
- Application logs
- Analytics
- Error messages
- Ordinary reports

Do not persist the bearer credential in browser localStorage.

After successful recovery:

- Establish a temporary authenticated browser session.
- Regenerate the PHP session ID.
- Authorise access to the corresponding saved session.
- Load the latest version.
- Display the available version history.

Users must be able to recover the same saved session
on different devices.

The persistent recovery ID remains stable across versions
and ordinary browser session expiration.

Provide an explicit Close Session action.

Use:

- Secure cookies
- HttpOnly cookies
- SameSite protection
- Strict native PHP session handling
- Temporary session expiration
- CSRF protection
- Session fixation protection

Provide a way to delete the entire saved planning session.

Deletion must immediately revoke subsequent access.

## 56. Immutable version history

Every saved session supports multiple immutable versions
under the same persistent recovery ID.

Each version must include:

- Internal version ID
- Sequential version number within the planning session
- Parent version ID where applicable
- Creation timestamp in UTC
- Optional user-defined title
- Optional change description
- Complete financial input snapshot
- All scenarios
- Relevant financing offers
- Retirement contract information
- Document checklist status
- Financial assumptions
- Input schema version
- Financial engine version
- Application version
- Relevant financial rule versions

Where necessary, store calculated output summaries
to preserve historical reproducibility.

Users must be able to:

- Save a new version
- List previous versions
- Open an earlier version
- Compare versions
- Restore an earlier version as a new working state
- Create a new version from an older version
- Export an individual version

Never overwrite previous saved versions.

Do not silently recalculate historical versions with
changed formulas and present those results as the
original calculation.

Distinguish:

- Originally saved results
- Results recalculated with the current engine

Use transactions and optimistic concurrency control
to prevent conflicting saves and lost updates.

Implement configurable session, scenario and version limits.

Communicate storage limits clearly.

---

# PART XIII — DATABASE AND SECURITY

## 57. Database

Use MariaDB with InnoDB and utf8mb4.

Suggested tables:

    planning_sessions
    planning_versions
    application_schema_migrations
    rate_limit_buckets

Add further tables where justified by the approved design.

Use:

- Appropriate foreign keys
- Unique constraints
- Indexes
- Transactions
- Integrity constraints
- Explicit schema versions

Use JSON snapshots where their flexibility is beneficial.

Verify JSON support against the actual MariaDB version.

Do not rely on MySQL-only features.

Store timestamps consistently in UTC.

Protect financial precision through:

- Integer minor units for persisted monetary amounts
  where appropriate
- DECIMAL fields where appropriate
- Documented calculation precision
- Explicit rounding rules
- Reference fixtures and numerical regression tests

Do not store financial values as formatted strings.

Provide executable database migrations.

Protect migration operations from public access.

## 58. Security requirements

Treat OpenWealth as an application handling sensitive
financial data.

Use security-by-design principles.

Target relevant OWASP ASVS Level 2 requirements,
without claiming formal certification.

Reference:

https://cheatsheetseries.owasp.org/

Create a documented threat model covering:

- Recovery credential guessing
- Recovery credential theft
- Session hijacking
- Cross-session data access
- Insecure direct object references
- SQL injection
- Cross-site scripting
- Cross-site request forgery
- Session fixation
- Request replay
- Concurrent saves
- Sensitive data exposure
- Export abuse
- Infrastructure misconfiguration
- Database exhaustion
- Resource exhaustion

Implement:

- Native prepared SQL statements
- Server-side validation
- Context-aware output encoding
- CSRF protection
- Strict session ownership checks
- Secure HTTP headers
- Content Security Policy
- Referrer-Policy
- X-Content-Type-Options
- Frame protection
- HTTPS enforcement
- Safe error handling
- Strict content-type validation
- Request body limits
- Safe JSON parsing
- Secret management

All private financial responses must use:

    Cache-Control: no-store

Never cache private financial responses in shared caches.

A public or internal version ID must never be sufficient
to access saved financial information.

Every saved-version request must be scoped to the currently
authorised planning session.

Inspect the capabilities of native PHP authenticated
encryption provided by supported extensions.

For persistent sensitive financial snapshots, prefer
application-level authenticated encryption using
verified native cryptographic functionality.

Keep encryption keys outside the public web root.

Document key lifecycle, backup and recovery procedures.

If the hosting environment cannot provide the verified
cryptographic capability required by the approved design,
raise the issue before public deployment.

Do not implement custom cryptographic algorithms.

Never expose production stack traces, SQL errors,
credentials, internal paths or configuration details.

---

# PART XIV — DDOS AND ABUSE MITIGATION

## 59. Mandatory application-layer protection

Implement defence-in-depth against automated abuse,
denial-of-service attempts and resource exhaustion.

All mandatory controls must work on ALL-INKL shared
hosting without external services.

Do not claim that PHP alone can protect against
volumetric network-level DDoS attacks.

Clearly document the distinction between:

- Application-layer mitigation
- Web server-level protection
- Hosting provider network-level protection

Provider-level DDoS capabilities must be independently
confirmed before making public protection claims.

## 60. Rate limiting

Implement configurable rate limiting for:

- General dynamic HTTP requests
- New persistent session creation
- Recovery credential attempts
- Financial simulation requests
- Sensitivity analysis
- Version saves
- JSON imports
- Report generation
- Exports
- Session deletion

Use an appropriate combination of:

- Per-client limits
- Per-authenticated-session limits
- Endpoint-specific limits
- Global resource consumption ceilings

Use different limits for endpoints with different
computational costs.

Avoid relying exclusively on IP addresses because
legitimate users may share an IP address.

Use bounded storage-efficient rate-limiting mechanisms.

Apply relevant early rejection controls before
expensive session access, database operations,
financial calculations or exports whenever possible.

The rate limiter must not itself cause unbounded:

- File creation
- Database insertion
- Memory consumption
- Storage consumption
- Operational log growth

Use atomic updates.

Expire old rate-limit records.

If using client-address-derived identifiers, minimise
retention and do not needlessly store raw IP addresses
in application tables.

Return HTTP 429 with Retry-After where appropriate.

Return HTTP 503 where service capacity is exhausted.

Do not trust arbitrary X-Forwarded-For headers.

Only trust forwarded addresses from explicitly verified
and configured proxy infrastructure.

Do not use long PHP sleep calls as an anti-abuse mechanism.

## 61. Resource limits

Define configurable limits for:

- Request body size
- JSON nesting depth
- Properties per scenario
- Mortgage components per scenario
- Financing offers per session
- Retirement contracts per household
- Scenarios per session
- Versions per session
- Maximum simulation horizon
- Sensitivity grid dimensions
- Maximum imported file size
- Maximum report size
- Maximum spreadsheet row count
- Relevant execution time
- Maximum concurrent expensive workloads where
  feasible within shared-hosting constraints

Ensure private reports are generated on demand and
are not exposed through predictable public URLs.

Remove temporary report files after generation.

Optimise anonymous public pages to avoid unnecessary
database access.

Cache public static assets appropriately.

Provide a documented emergency maintenance mode that
the operator can activate without a public administration
interface.

Provide an operational abuse-response runbook.

Do not perform destructive or high-volume tests against
shared production hosting without explicit authorisation.

---

# PART XV — PRIVACY AND DATA PROTECTION

## 62. Privacy by design

Do not collect unnecessary personal information.

Do not implement:

- Advertising
- Tracking pixels
- Third-party analytics
- Browser fingerprinting
- Third-party fonts
- Third-party runtime scripts
- External financial tracking
- Data monetisation

All runtime assets must be hosted locally.

Do not request:

- Real names
- Email addresses
- Detailed residential addresses
- Employer identities
- Bank account numbers
- Identity documents
- Credit reports
- Medical documents
- Original bank application documents

Use anonymous financial input wherever possible.

Do not log:

- Recovery credentials
- Financial input snapshots
- Financial results
- Private request bodies
- Report contents

Provide configurable retention periods for:

- Inactive saved sessions
- Temporary browser sessions
- Rate-limit records
- Application logs
- Backups

Display the applicable retention policy before saving.

Allow users to export their saved data and delete
their planning session and all associated versions.

Explain that deleted records may temporarily remain
in restricted backups until those backups expire.

Provide German and English:

- Privacy notice templates
- Legal notice templates
- Security disclosure information
- Financial simulation limitations

Do not invent operator identities or contact details.

Do not claim GDPR compliance merely because the
application is hosted in Germany.

Document the actual operational and legal responsibilities
that must be addressed before public launch.

---

# PART XVI — TESTING AND VERIFICATION

## 63. Automated testing

Implement comprehensive automated testing.

Provide a PHP CLI test runner that can execute the
mandatory tests without external infrastructure.

PHPUnit or other development libraries may be used
locally if justified.

Do not require them in the production runtime.

Test at minimum:

- Mortgage annuity calculations
- Zero-interest loans
- Invalid loan inputs
- Negative amortisation
- Final mortgage payments
- Refinancing
- Special repayment eligibility
- Multiple loan components
- Building society advance financing
- Delayed Bauspar allocation
- Property acquisition costs
- Property sale proceeds
- Existing debt settlement
- Collateral substitution
- Rental cash flow
- Maintenance reserve accounting
- Investment compounding
- Negative investment returns
- Inflation adjustment
- Retirement contributions
- Salary conversion changes
- Riester withdrawal scenarios
- Wohnfoerderkonto modelling
- Restricted pension capital
- Occupational pension restrictions
- Retirement affordability
- Scenario duplication
- Property sale break-even searches
- Non-existent break-even points
- Affordability
- Cash deficits
- Sensitivity analysis
- Report generation
- JSON import and export
- Genuine PDF, XLSX and XLS output
- CSV formula injection protection
- Localised number parsing
- Session creation
- Recovery ID generation
- Session recovery
- Invalid session credentials
- Session expiration
- Cross-session access attempts
- Version immutability
- Version restoration
- Concurrent saves
- CSRF protection
- Rate limiting
- Global resource limits
- Session deletion
- Data retention cleanup

## 64. Independent financial reference fixtures

Fixture A:

    Mortgage principal: EUR 900,000
    Nominal annual interest: 4.8%
    Full repayment term: 28 years
    Monthly payments: 336

Expected monthly payment:

    Approximately EUR 4,874.75

Verify:

- Total principal repayment equals the initial principal.
- Final outstanding principal is zero within the
  documented numerical tolerance.
- The final payment is adjusted correctly.
- Interest and principal accounting reconcile.

Fixture B:

    Total acquisition budget: EUR 1,000,000
    Acquisition costs: 8% of the purchase price

Expected:

    Property price: approximately EUR 925,925.93
    Acquisition costs: approximately EUR 74,074.07

Fixture C:

    Nominal annual investment return: 2%
    Annual inflation: 2%

Expected:

    Real annual return: 0%

Create further independently derived reference fixtures
for:

- Property sale and retained-property comparisons
- Multiple financing offers
- Bridge financing
- Bauspar combination financing
- Restricted retirement assets
- Eligible retirement capital release
- Pension contribution suspension
- Retirement income modelling

Add accounting invariant tests.

Mandatory invariant:

    net wealth = total assets - total liabilities

Verify that selling a property at market value without
taxes or transaction costs does not automatically
increase net wealth.

Verify that transferring pension capital into property
equity does not double-count the capital.

Verify that a Bauspar savings balance is no longer
recorded as available savings after it has been
used to settle the advance loan.

Verify that a mortgage principal repayment is never
counted twice.

Use synthetic demonstration households.

Do not expose or embed the original product owner's
personal financial circumstances in public examples.

## 65. Performance verification

Optimise for shared hosting.

Use:

- Minimal PHP bootstrap overhead
- Minimal necessary database queries
- Indexed credential lookups
- Efficient persistence
- Bounded simulation complexity
- No database query inside a monthly simulation loop
- Debounced interactive requests
- Cancellation or rejection of obsolete calculation requests
- Cacheable local static assets

Release PHP session locks before long-running calculations
when this can be done safely.

Establish measurable local performance benchmarks.

Distinguish local benchmark results from actual
ALL-INKL production measurements.

## 66. Accessibility verification

Test:

- Keyboard-only navigation
- Screen reader semantics
- Visible focus states
- Form validation
- Contrast
- Mobile layouts
- Desktop layouts
- Chart alternatives
- Large numerical values
- German and English text lengths
- Report readability

Do not claim accessibility compliance solely on the
basis of an automated scanner.

---

# PART XVII — OPERATIONS AND DEPLOYMENT

## 67. Operational maintenance

Provide PHP CLI maintenance commands or scripts for:

- Database migrations
- Configuration validation
- Health checks
- Expired session cleanup
- Rate-limit cleanup
- Database integrity checks
- Backup generation
- Backup verification
- Backup restoration
- Test execution

Use ALL-INKL CronJobs for periodic maintenance.

Verify how the target environment invokes CronJobs
before implementing integrations.

If a secure HTTP-triggered maintenance operation is
unavoidable, explicitly document and protect it.

Prefer CLI maintenance operations.

Never expose unauthenticated maintenance endpoints.

Store backups outside the web root.

Protect backup files and configuration secrets
with restrictive permissions.

Test restoration before claiming that backup procedures
have been verified.

## 68. Deployment package

Create a deployable production package containing:

- Application code
- Production dependencies
- Local frontend assets
- Database migrations
- Production configuration example
- Maintenance scripts
- Deployment instructions

Exclude:

- Development credentials
- Test databases
- Personal financial fixtures
- Temporary files
- Development-only dependencies
- Internal development logs
- Unnecessary build artifacts

The final deployment package must not require additional
production infrastructure beyond the verified ALL-INKL
hosting capabilities.

## 69. ALL-INKL deployment documentation

Provide German and English step-by-step instructions:

1. Create a MariaDB database in KAS.
2. Configure database access.
3. Select a supported PHP version.
4. Verify required PHP extensions.
5. Create or select a domain or subdomain.
6. Configure its document root to public/.
7. Configure HTTPS.
8. Upload the application.
9. Configure production credentials outside the web root.
10. Set appropriate filesystem permissions.
11. Execute database migrations.
12. Configure scheduled maintenance.
13. Execute health checks.
14. Verify HTTP security headers.
15. Verify saving and recovering planning sessions.
16. Verify report downloads.
17. Verify backups and restoration.
18. Configure monitoring and emergency response procedures.

Do not access or modify the owner's real hosting account
without explicit authorisation.

Do not deploy to production automatically.

---

# PART XVIII — OPEN-SOURCE GOVERNANCE

## 70. Documentation

Create and maintain:

    README.md
    README.de.md
    AGENTS.md
    ARCHITECTURE.md
    FINANCIAL_MODEL.md
    PENSION_MODEL.md
    FINANCING_MODEL.md
    THREAT_MODEL.md
    SECURITY.md
    DEPLOYMENT.md
    DEPLOYMENT.de.md
    OPERATIONS.md
    PRIVACY.md
    CONTRIBUTING.md
    CODE_OF_CONDUCT.md
    CHANGELOG.md

Document:

- Architecture decisions
- Financial formulas
- Numerical precision and rounding
- Assumptions
- Database schema
- Input schema versioning
- Financial engine versioning
- Country-specific financial rules
- Session security
- Recovery credential handling
- Security boundaries
- DDoS mitigation limitations
- Maintenance procedures
- Deployment prerequisites
- Backup and restoration
- Testing
- Known limitations
- Release procedures

Use semantic versioning.

Version financial calculation behaviour independently
where necessary for historical reproducibility.

Maintain source provenance for financial and
country-specific rules.

## 71. Licensing

OpenWealth is intended to become an independent
open-source application.

Preserve any existing repository licence.

If no licence has been selected, propose Apache-2.0
and explain the choice.

Do not add or replace the project licence without
the repository owner's approval.

Maintain a third-party dependency and licence inventory.

Use original application code and design.

Do not recreate proprietary financial software interfaces
or copy private financial institution implementations.

---

# PART XIX — DELIVERY PLAN

## 72. Implementation milestones

Use the approved Superpowers plan to refine the
following proposed milestones.

Milestone 1 — Architecture and financial foundation

- Approved design specification
- Financial domain model
- Monthly simulation engine
- Independent financial tests
- Accounting invariants

Milestone 2 — Initial usable application

- PHP application structure
- Bilingual interface
- Household data model
- Real estate model
- Mortgage calculator
- Investment model
- Interactive scenario comparison

Milestone 3 — Persistent sessions

- MariaDB schema
- Secure recovery IDs
- Temporary browser sessions
- Immutable version history
- Session recovery
- Session deletion
- Import and export foundations

Milestone 4 — Advanced financing

- Bank offer management
- Multi-component financing
- Special repayments
- Refinancing
- Bridge financing
- Bauspar combination financing
- Collateral modelling

Milestone 5 — Retirement planning

- Retirement contract model
- Riester and Wohn-Riester
- Ruerup
- Occupational pensions
- Pension contribution strategies
- Retirement affordability
- Property financing with eligible retirement assets

Milestone 6 — Decision analysis

- Property sale break-even
- Affordability
- Investment vs repayment comparison
- Conservative lender perspective
- Stress testing
- Sensitivity analysis

Milestone 7 — Advisory preparation and reports

- Guided questionnaire
- Dynamic document readiness checklist
- Financing dossier
- Bank offer comparison report
- PDF
- Markdown
- XLSX
- XLS
- CSV
- JSON

Milestone 8 — Security and production hardening

- Threat model verification
- Session security review
- Access control tests
- Rate limiting
- Application-layer abuse mitigation
- Resource consumption limits
- Privacy controls
- Retention policies
- Dependency review

Milestone 9 — Final verification

- Full regression suite
- Independent financial review
- Security review
- Accessibility review
- Performance review
- Hosting compatibility assessment
- Deployment package
- Backup and restoration tests
- German and English documentation
- Requirements traceability verification

Security requirements and tests must be implemented
from the beginning of each relevant milestone.

Do not defer basic security controls until milestone 8.

Each milestone must leave a coherent, testable application
state.

Do not interpret the milestones as permission to deliver
only an MVP and omit the remaining mandatory requirements.

---

# PART XX — DEFINITION OF DONE

## 73. Acceptance criteria

OpenWealth is complete only when:

- The required application source code exists.
- PHP and MariaDB are used successfully.
- Production requirements fit the verified ALL-INKL
  hosting capabilities.
- German and English interfaces are complete.
- Anonymous calculations work without registration.
- Financial simulations are independently verified.
- Multiple properties and mortgages can be modelled.
- Multiple bank financing offers can be captured.
- Complex financing components can be linked.
- Bauspar combination financing is modelled correctly.
- Special repayments and refinancing are supported.
- Existing pension contracts are included.
- Restricted pension assets are not counted as
  freely available equity.
- Riester, Wohn-Riester, Ruerup and occupational
  pension restrictions are represented correctly.
- Long-term retirement affordability can be assessed.
- Multiple financial scenarios can be compared.
- Property sale break-even analysis works.
- Nominal and real wealth simulations work.
- Stress tests and sensitivity analysis work.
- Guided financial consultation preparation works.
- Document readiness checklists work.
- Users can create a persistent passwordless session.
- Recovery IDs are cryptographically secure.
- Users can recover sessions across devices.
- Multiple immutable versions remain accessible
  under the same recovery ID.
- Historical version behaviour is documented.
- Version comparison and restoration work.
- Saved sessions can be deleted.
- PDF, Markdown, XLSX, XLS, CSV and JSON reports
  are genuine and correctly generated.
- Relevant reports are bilingual.
- Reports do not expose recovery credentials.
- No sensitive financial inputs appear in application logs.
- Access controls are verified.
- Application-layer abuse mitigation works.
- Resource consumption is explicitly bounded.
- Network-level DDoS protection limitations are documented.
- Production secrets remain outside the public web root.
- Database migrations work.
- Backup and restoration procedures are tested.
- Responsive layouts are verified.
- Accessibility has been reviewed.
- Automated regression tests pass.
- No known unresolved critical or high-severity
  security findings remain.
- Every mandatory requirement is represented in
  the traceability matrix.
- Deployment and operational documentation are complete.

Do not mark an acceptance criterion as passed without
verification evidence.

If external prerequisites prevent full verification,
explicitly distinguish incomplete verification
from an actual failure or completed capability.

## 74. Final delivery

Deliver:

1. Complete OpenWealth source code.
2. Approved architecture specification.
3. Database schema and migrations.
4. Financial simulation engine.
5. Automated tests and reference fixtures.
6. Production deployment package.
7. German and English user documentation.
8. Financial model documentation.
9. Retirement model documentation.
10. Financing offer model documentation.
11. Threat model.
12. Security documentation.
13. ALL-INKL deployment instructions.
14. Operational maintenance instructions.
15. Requirements traceability matrix.
16. Test and review results.
17. Known limitations.
18. Final production readiness assessment.

The final assessment must distinguish:

- Implemented and verified
- Implemented but not verified on the target hosting
- Not implemented
- Blocked by an external requirement
- Requires operator or product-owner confirmation

Do not use unverified statements such as:

- Fully secure
- Completely GDPR compliant
- DDoS proof
- Guaranteed financial accuracy
- Production-ready

unless the actual scope of the claim is clearly defined
and supported by evidence.

---

# 75. Start now

Begin by activating the applicable Superpowers skills.

Inspect the repository and existing project instructions.

Use brainstorming to validate the product architecture
against this complete specification.

Treat this prompt as the authoritative product requirements
baseline, subject to explicitly approved changes.

Produce the design specification.

Then follow the Superpowers approval, planning,
Git isolation, implementation, review and verification
workflow.

Build OpenWealth incrementally and continue through
the approved implementation plan until all mandatory
requirements have been implemented and verified or
explicitly identified as blocked.

Prioritise:

1. Mathematical correctness
2. Security and privacy
3. Financial transparency
4. Hosting compatibility
5. Usability
6. Accessibility
7. Maintainability
8. Operational simplicity

Build a product that an individual maintainer can
operate sustainably for years.

OpenWealth should empower people to understand
their financial decisions, rather than asking
them to trust a black box.

Start with the Superpowers brainstorming workflow now.
