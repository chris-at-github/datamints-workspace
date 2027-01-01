import {
  BanIcon,
  BellIcon,
  CheckIcon,
  CircleAlertIcon,
  ClockIcon,
  HammerIcon,
  KeyRoundIcon,
  RefreshCwIcon,
  RotateCcwIcon,
  SendIcon,
  Trash2Icon,
  UserIcon,
  WrenchIcon,
  XIcon,
} from "lucide-react";
import { ActionBar, ActionBarNote, ActionBarSpacer } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import type { ButtonVariant } from "@/components/Button/button-class-name";
import { Card } from "@/components/Card/Card";
import { CardList, CardListItem } from "@/components/CardList/CardList";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Choice, ChoiceGroup } from "@/components/Choice/Choice";
import { Collapsible } from "@/components/Collapsible/Collapsible";
import { DataTable, DataTableApp, DataTableCell, DataTableHead, Result } from "@/components/DataTable/DataTable";
import { Composer, ComposerColumns, ComposerGroup, ComposerHeader, ComposerToolbar } from "@/components/Composer/Composer";
import { DetailHeader } from "@/components/DetailHeader/DetailHeader";
import { EmailPreview } from "@/components/EmailPreview/EmailPreview";
import { EmptyState } from "@/components/EmptyState/EmptyState";
import { Field, fieldLabelTagClassName, fieldToggleClassName } from "@/components/Field";
import { FileList, FileListItem } from "@/components/FileList/FileList";
import { Diff } from "@/components/Diff/Diff";
import { FileUpload } from "@/components/FileUpload/FileUpload";
import { Indicator } from "@/components/Indicator/Indicator";
import { InlineBar } from "@/components/InlineBar/InlineBar";
import { ListRow } from "@/components/ListRow/ListRow";
import { ListSection, ListSectionPanel } from "@/components/ListSection/ListSection";
import { Live } from "@/components/Live/Live";
import { Loading } from "@/components/Loading/Loading";
import { MetaList, MetaListItem } from "@/components/MetaList/MetaList";
import { NavigationButton, NavigationGroup, NavigationLink } from "@/components/Navigation/Navigation";
import { Notice } from "@/components/Notice/Notice";
import { PageHeader } from "@/components/PageHeader/PageHeader";
import { Panel } from "@/components/Panel/Panel";
import { RecipientList, RecipientListItem } from "@/components/RecipientList/RecipientList";
import { RichText } from "@/components/RichText/RichText";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Segmented } from "@/components/Segmented/Segmented";
import { Status } from "@/components/Status/Status";
import { Tabs } from "@/components/Tabs";
import { Tag } from "@/components/Tag/Tag";
import { Ticket } from "@/components/Ticket/Ticket";
import { TicketNumber } from "@/components/Ticket/TicketNumber";
import { TicketBadge } from "@/components/TicketBadge/TicketBadge";
import { Time } from "@/components/Time/Time";
import { Tooltip } from "@/components/Tooltip";
import { AppShell } from "@/modules/AppShell/AppShell";
import styles from "./components.module.css";
import { DialogDemo } from "./DialogDemo";
import { RICH_TEXT, STAGES } from "./demo-data";
import { MenuPopoverDemo } from "./MenuPopoverDemo";
import { PickerDemo } from "./PickerDemo";
import { Specimen } from "./Specimen";
import { ToastDemo } from "./ToastDemo";

const VARIANTS: ButtonVariant[] = ["default", "primary", "ghost", "danger"];
const VARIANT_NAMES: Record<ButtonVariant, string> = {
  default: "Default",
  primary: "Primary",
  ghost: "Ghost",
  danger: "Danger",
};

// Stands for the content of a list row or card.
function Entry({ title, details }: { title: string; details: string }) {
  return (
    <div className={styles.entry}>
      <strong className={styles.entry__title}>{title}</strong>
      <span className={styles.entry__details}>{details}</span>
    </div>
  );
}

// Content of a tab as on a list page: the section brings the same side spacing as the toolbar.
function TabEntries({ heading }: { heading: string }) {
  return (
    <ListSection heading={heading}>
      <ListSectionPanel>
        <CardList>
          <CardListItem>
            <ListRow main={<Entry title="Excel export fails" details="5218 | Support" />} />
          </CardListItem>
        </CardList>
      </ListSectionPanel>
    </ListSection>
  );
}

const DIFF_BEFORE = "## Goal\nThe export should run faster.\n\n- [ ] Excel\n- [ ] CSV\n- [ ] PDF\n- [ ] Word\n- [ ] Mail";
const DIFF_AFTER = "## Goal\nThe export should run faster and at night.\n\n- [ ] Excel\n- [ ] CSV\n- [ ] PDF\n- [ ] Word";

// All components with their variants; the route only exists in development, see src/routes.ts.
export default function ComponentsPage() {
  return (
    <AppShell>
      <title>Components | Workspace</title>
      <PageHeader
        title="Components"
        lede={
          <>
            Building blocks of all areas. Colours only from <code>--theme-*</code>, sizes only from the tokens.
          </>
        }
      />
      <Section isTight>
        <Specimen
          name="Button"
          classes=".button"
          note="Without border. Default grey, Primary for the one main action per area, Ghost for quiet actions, Danger for the confirm step. Modifiers: --small, --icon."
        >
          <div className={styles.matrix}>
            <span />
            {VARIANTS.map((variant) => (
              <span key={variant} className={styles.matrix__head}>
                {VARIANT_NAMES[variant]}
              </span>
            ))}
            <span className={styles.matrix__head}>Normal</span>
            {VARIANTS.map((variant) => (
              <Button key={variant} variant={variant}>
                Grant
              </Button>
            ))}
            <span className={styles.matrix__head}>With icon</span>
            {VARIANTS.map((variant) => (
              <Button key={variant} variant={variant} icon={SendIcon}>
                Send …
              </Button>
            ))}
            <span className={styles.matrix__head}>Icon only</span>
            {VARIANTS.map((variant) => (
              <Button.Icon key={variant} variant={variant} icon={BanIcon} aria-label="Revoke" data-tooltip="Revoke" />
            ))}
            <span className={styles.matrix__head}>Small</span>
            {VARIANTS.map((variant) => (
              <Button key={variant} variant={variant} size="small" icon={CheckIcon}>
                Grant
              </Button>
            ))}
            <span className={styles.matrix__head}>Disabled</span>
            {VARIANTS.map((variant) => (
              <Button key={variant} variant={variant} disabled>
                Save
              </Button>
            ))}
          </div>
          <div className={styles.specimen__row}>
            <Button size="small" icon={CheckIcon}>
              Grant
            </Button>
            <Button.Icon size="small" variant="ghost" icon={XIcon} aria-label="Reject" data-tooltip="Reject" />
            <Button size="small" variant="danger" icon={BanIcon}>
              Revoke?
            </Button>
            <Button size="small" icon={CheckIcon} isLoading>
              Grant
            </Button>
          </div>
          <Button.Split>
            <Button icon={RefreshCwIcon}>Reload</Button>
            <Button.Icon icon={BellIcon} aria-label="Notifications" data-tooltip="Notifications" />
          </Button.Split>
        </Specimen>

        <Specimen
          name="Indicator"
          classes=".indicator"
          note="Counter in navigation, tabs and headings. --primary when something waits for you."
        >
          <div className={styles.specimen__row}>
            <Indicator>3</Indicator>
            <Indicator>12</Indicator>
            <Indicator isPrimary>4</Indicator>
            <Indicator isPrimary>128</Indicator>
          </div>
        </Specimen>

        <Specimen
          name="Tooltip"
          classes="[data-tooltip]"
          note='Replaces the title attribute. Above by default; data-tooltip-position="right" or "bottom"; data-tooltip-align="end" at the right edge. Icon buttons still need aria-label.'
        >
          <div className={`${styles.specimen__row} ${styles["specimen__row--tooltips"]}`}>
            <Button.Icon size="small" icon={BanIcon} aria-label="Revoke access" data-tooltip="Revoke access" />
            <Button
              size="small"
              variant="ghost"
              icon={RefreshCwIcon}
              data-tooltip="Reload recipients, attachments and stages from Odoo"
              data-tooltip-position="bottom"
            >
              Reload
            </Button>
            <span>
              Last call <Time isoString="2026-12-03T18:20:00" format="day" />
            </span>
          </div>
        </Specimen>

        <Specimen
          name="Tooltip in a container"
          classes="Tooltip"
          note="Only where a container with overflow would cut off data-tooltip."
        >
          <div className={styles.specimen__row}>
            <Tooltip>
              <Tooltip.Trigger render={<Button size="small" />}>Hover or focus me</Tooltip.Trigger>
              <Tooltip.Popup>Rendered at the end of the page</Tooltip.Popup>
            </Tooltip>
          </div>
        </Specimen>

        <Specimen
          name="Navigation"
          classes=".navigation"
          note="Groups with a label. Below 60rem an icon bar with tooltips; the counter becomes a badge on the icon."
        >
          <Panel>
            <NavigationGroup label="Time">
              <NavigationLink to="/components" icon={ClockIcon} label="Active entry" />
            </NavigationGroup>
            <NavigationGroup label="Tickets">
              <NavigationLink to="/" icon={HammerIcon} label="Other entry" />
              <NavigationLink
                to="/"
                icon={KeyRoundIcon}
                label="With counter"
                count={4}
                isCountPrimary
                countLabel="4 items need you"
              />
              <NavigationButton icon={UserIcon} label="Button, e.g. for a menu" />
            </NavigationGroup>
          </Panel>
        </Specimen>

        <Specimen
          name="Status and tag"
          classes=".status, .tag"
          note="Status dots are used on the detail page only. Tags sit in the meta line of the ticket cell."
        >
          <div className={styles.specimen__row}>
            <Status state="pending">Pending</Status>
            <Status state="active">Active</Status>
            <Status state="revoked">Revoked</Status>
          </div>
          <div className={styles.specimen__row}>
            <Tag variant="quiet" icon={RotateCcwIcon}>
              Asked again, revoked earlier
            </Tag>
            <Tag>Default</Tag>
            <Tag variant="primary">Primary</Tag>
          </div>
        </Specimen>

        <Specimen
          name="Choice card"
          classes=".choice-group, .choice"
          note="For ambiguous ticket numbers. The selected card gets the same Primary frame as the segmented control."
        >
          <ChoiceGroup aria-label="Ticket 5218">
            <Choice name="demo-choice" value="hd" defaultChecked>
              <Entry title="Excel export fails" details="5218 | Support" />
            </Choice>
            <Choice name="demo-choice" value="pr">
              <Entry title="Rework the export" details="5218 | Internal" />
            </Choice>
          </ChoiceGroup>
        </Specimen>

        <Specimen
          name="Segmented control"
          classes=".segmented"
          note="Exactly one option active, marked with a Primary frame."
        >
          <Segmented options={STAGES} defaultValue="progress" aria-label="Stage after sending" />
          <Segmented
            options={[
              { value: "edit", label: "Edit" },
              { value: "preview", label: "Preview" },
            ]}
            defaultValue="edit"
            size="small"
            aria-label="Mode"
          />
        </Specimen>

        <Specimen
          name="Form fields"
          classes=".field, .input, .textarea, .select, .checkbox"
          note="Labels in small caps, hint below in small grey text. Fields without frame, filled with --theme-field. Focus: Primary outline. Invalid: error outline plus small red text."
        >
          {(["muted", "default"] as const).map((theme) => (
            <Panel key={theme} theme={theme}>
              <div className={styles.specimen__fields}>
                <Field>
                  <Field.Label>Title</Field.Label>
                  <Field.Control defaultValue="Testeintrag CP" />
                </Field>
                <Field>
                  <Field.Label>Ticket number</Field.Label>
                  <Field.Hint>For example O-8797</Field.Hint>
                  <Field.Control placeholder="O-8797" />
                </Field>
                <Field>
                  <Field.Label>Message</Field.Label>
                  <Field.Hint>Markdown: paragraphs, lists, bold, links</Field.Hint>
                  <Field.Textarea isCompact rows={4} defaultValue={"Hallo,\n\nanbei die aktualisierte Version."} />
                </Field>
                <Field invalid>
                  <Field.Label>Message</Field.Label>
                  <Field.Textarea isCompact rows={4} defaultValue="# Überschrift" />
                  <Field.Error match>Line 1: headings are not allowed.</Field.Error>
                </Field>
                <Field>
                  <Field.Label>Project</Field.Label>
                  <Field.Select defaultValue="intern">
                    <option value="intern">datamints - INTERN</option>
                    <option value="aukom">Support · AUKOM</option>
                  </Field.Select>
                </Field>
                <Field.Set legend="Options">
                  <CheckboxField defaultChecked>Attach testprotokoll.pdf</CheckboxField>
                  <CheckboxField>Attach export-komplett.zip</CheckboxField>
                </Field.Set>
                <Field disabled>
                  <Field.Label>Requested as</Field.Label>
                  <Field.Control defaultValue="5218" />
                </Field>
                <Field isNarrow>
                  <Field.Label>
                    Number <Tag variant="quiet" className={fieldLabelTagClassName}>Optional</Tag>
                  </Field.Label>
                  <Field.Control defaultValue="8797" />
                </Field>
                <Field>
                  <Field.Header>
                    <Field.Label>Description</Field.Label>
                    <Field.Tools>
                      <Segmented
                        options={[
                          { value: "edit", label: "Edit" },
                          { value: "preview", label: "Preview" },
                        ]}
                        defaultValue="edit"
                        size="small"
                        aria-label="Mode"
                      />
                    </Field.Tools>
                  </Field.Header>
                  <Field.Textarea isCompact rows={3} defaultValue="Der Export bricht nach 500 Zeilen ab." />
                  <CheckboxField className={fieldToggleClassName}>Show original</CheckboxField>
                </Field>
                <Field.Row>
                  <Field>
                    <Field.Label>Start</Field.Label>
                    <Field.Control defaultValue="09:00" />
                  </Field>
                  <Field>
                    <Field.Label>End</Field.Label>
                    <Field.Control defaultValue="10:00" />
                  </Field>
                  <Field>
                    <Field.Label nativeLabel={false} render={<span />}>
                      Time
                    </Field.Label>
                    <Field.Value>01:00</Field.Value>
                  </Field>
                </Field.Row>
              </div>
            </Panel>
          ))}
          <div className={styles.specimen__row}>
            <Field.Select size="small" defaultValue="week" aria-label="Range">
              <option value="week">This week</option>
              <option value="month">This month</option>
            </Field.Select>
          </div>
        </Specimen>

        <Specimen
          name="Diff"
          classes=".diff, .diff-columns"
          note="Compares two plain texts. In one text to check an own change, side by side for two versions."
        >
          <Diff before={DIFF_BEFORE} after={DIFF_AFTER} />
          <Diff before={DIFF_BEFORE} after={DIFF_AFTER} headings={{ before: "In Odoo", after: "Your text" }} />
        </Specimen>

        <Specimen
          name="File upload"
          classes=".file-upload"
          note="Button and drop area for several files. The parent uploads them and shows errors."
        >
          <FileUpload onSelect={() => undefined} />
          <FileUpload isLoading onSelect={() => undefined} />
        </Specimen>

        <Specimen name="File list" classes=".file-list" note="Files with size, state as Tag and small actions.">
          <FileList aria-label="Example files">
            <FileListItem
              name="testprotokoll.pdf"
              size={421_888}
              actions={<Button.Icon size="small" variant="ghost" icon={XIcon} aria-label="Remove testprotokoll.pdf" data-tooltip="Remove" data-tooltip-align="end" />}
            />
            <FileListItem
              name="Screenshot_2026-12-01_ein_sehr_langer_Dateiname_ohne_Leerzeichen_aus_dem_Shop_Checkout.png"
              size={2_411_724}
              status={<Tag>Not transferred</Tag>}
            />
          </FileList>
        </Specimen>

        <Specimen name="Email preview" classes=".email-preview" note="Text of a mail as the recipient gets it, on a muted surface.">
          <Panel>
            <EmailPreview
              isCompact
              aria-label="Example mail"
              html="<p>Hallo Frau Muster,</p><p>der Export läuft wieder. Bitte prüfen Sie:</p><ul><li>den Export mit mehr als 500 Zeilen</li><li>das <strong>Datum</strong> der letzten Zeile</li></ul><p>Viele Grüße<br>Anna</p>"
            />
          </Panel>
        </Specimen>

        <Specimen name="Recipient list" classes=".recipient-list" note="Who gets a message, and who gets no mail.">
          <Panel>
            <RecipientList aria-label="Example recipients">
              <RecipientListItem name="Kim Muster" email="kim.muster@example.com" />
              <RecipientListItem name="Ben Beispiel" email="ben@example.com" isInbox />
              <RecipientListItem name="Buchhaltung" email="" />
            </RecipientList>
          </Panel>
        </Specimen>

        <Specimen
          name="Composer"
          classes=".composer"
          note="Form in a panel. ComposerHeader above, ComposerColumns for two columns, ComposerGroup starts a part with a ruler."
        >
          <Panel>
            <ComposerHeader>
              <h3>Ticket</h3>
            </ComposerHeader>
            <Composer>
              <ComposerColumns>
                <Field>
                  <Field.Label>Title</Field.Label>
                  <Field.Control defaultValue="Testeintrag CP" />
                </Field>
                <Field>
                  <Field.Label>Ticket number</Field.Label>
                  <Field.Control placeholder="O-8797" />
                </Field>
              </ComposerColumns>
              <ComposerGroup>
                <ComposerToolbar>
                  <Button size="small">Reload</Button>
                </ComposerToolbar>
                <Field.Set legend="Options">
                  <CheckboxField defaultChecked>Attach testprotokoll.pdf</CheckboxField>
                </Field.Set>
              </ComposerGroup>
            </Composer>
          </Panel>
        </Specimen>

        <Specimen
          name="Meta list"
          classes=".meta-list"
          note="Key facts of one record in a row. Labels in small caps, values below. Separated by rulers, two columns on small screens."
        >
          <MetaList>
            <MetaListItem term="Status">
              <Status state="active">Active</Status>
            </MetaListItem>
            <MetaListItem term="Stage in Odoo">In Bearbeitung</MetaListItem>
            <MetaListItem term="Last communication">
              <Live />
              Today, 18:20
            </MetaListItem>
          </MetaList>
        </Specimen>

        <Specimen
          name="Tabs"
          classes=".tabs"
          note="Filter within a page. Tabs share the full width, the active one is underlined in Primary."
        >
          <Tabs defaultValue="all">
            <Tabs.Toolbar>
              <Tabs.List aria-label="Filter">
                <Tabs.Tab value="all">All</Tabs.Tab>
                <Tabs.Tab value="needs">
                  Needs you <Indicator isPrimary>4</Indicator>
                </Tabs.Tab>
                <Tabs.Tab value="active">
                  Active <Indicator>6</Indicator>
                </Tabs.Tab>
              </Tabs.List>
            </Tabs.Toolbar>
            <Tabs.Panel value="all">
              <TabEntries heading="All" />
            </Tabs.Panel>
            <Tabs.Panel value="needs">
              <TabEntries heading="Needs you" />
            </Tabs.Panel>
            <Tabs.Panel value="active">
              <TabEntries heading="Active" />
            </Tabs.Panel>
          </Tabs>
        </Specimen>

        <Specimen
          name="Release list"
          classes=".list-section, .card-list, .list-row"
          note="Cards on a muted panel. A parent and its subtasks share one card."
        >
          <ListSection heading="Needs you" count={2} isCountPrimary isTight>
            <ListSectionPanel>
              <CardList>
                <CardListItem>
                  <ListRow
                    main={<Entry title="Excel export fails" details="5218 | Support" />}
                    actions={
                      <>
                        <Button size="small" variant="primary" icon={CheckIcon}>
                          Grant
                        </Button>
                        <Button.Icon size="small" variant="ghost" icon={XIcon} aria-label="Reject" data-tooltip="Reject" />
                      </>
                    }
                  />
                  <ListRow
                    isChild
                    main={<Entry title="Document the test cases" details="4479 | Internal" />}
                    actions={<Button.Icon size="small" icon={BanIcon} aria-label="Revoke" data-tooltip="Revoke" data-tooltip-align="end" />}
                  />
                </CardListItem>
                <CardListItem>
                  <ListRow
                    main={<Entry title="Finished entry" details="4480 | Internal" />}
                  />
                </CardListItem>
              </CardList>
              <ActionBar placement="panel">
                <Button variant="primary" icon={SendIcon}>
                  Transfer
                </Button>
                <ActionBarNote>2 selected</ActionBarNote>
              </ActionBar>
            </ListSectionPanel>
          </ListSection>
        </Specimen>

        <Specimen
          name="Collapsible section"
          classes=".collapsible"
          note="For parts of a list that can wait. Muted panel, heading as large as the section heading."
        >
          <Collapsible summary="No activity for more than 24 h" count={1}>
            <InlineBar>
              Finished more than a week ago
              <Button size="small">Archive all</Button>
            </InlineBar>
            <CardList>
              <CardListItem>
                <ListRow main={<Entry title="Login fails" details="5101 | Support" />} />
              </CardListItem>
            </CardList>
          </Collapsible>
        </Specimen>

        <Specimen name="Alert and notice" classes=".alert, .notice, .loading" note='Errors with role="alert" right below the action that failed.'>
          <Alert variant="error">Odoo did not respond. Nothing was changed. Try again in a moment.</Alert>
          <Alert variant="warning">
            The selected files have 4.6 MB. Some mail servers reject emails above 3 MB. You can still send.
          </Alert>
          <Notice icon={BellIcon} text="Get a browser notification when Claude Code requests a ticket.">
            <Button size="small" icon={BellIcon}>
              Enable notifications
            </Button>
          </Notice>
          <Loading>Loading recipients …</Loading>
        </Specimen>

        <Specimen name="Detail page" classes=".back-link, .detail-header, .section, .panel, .action-bar">
          <DetailHeader
            back={<BackLink to="/components">Back to the list</BackLink>}
            ticket={<Entry title="Excel export fails" details="5218 | Support" />}
            actions={<Button icon={BanIcon}>Revoke</Button>}
          />
          <Panel>
            <SectionHeading>Customer message</SectionHeading>
            <Field>
              <Field.Label>Message</Field.Label>
              <Field.Textarea isCompact rows={3} defaultValue="Hallo," />
            </Field>
            <ActionBar>
              <Button variant="primary" icon={SendIcon}>
                Send …
              </Button>
              <Button disabled>Save</Button>
              <ActionBarNote>Unsaved changes</ActionBarNote>
              <ActionBarSpacer />
              <Button variant="ghost" icon={Trash2Icon}>
                Discard
              </Button>
            </ActionBar>
            <ActionBar isStatic>
              <Button variant="primary">Create</Button>
              <ActionBarNote>isStatic</ActionBarNote>
            </ActionBar>
          </Panel>
        </Specimen>

        <Specimen
          name="Dialog"
          classes=".dialog, .dialog--small"
          note="Header white with Close top right (no Cancel), body and footer muted, only the body scrolls. Movable by the header on desktop. Mobile: full screen, small dialogs at the bottom."
        >
          <DialogDemo />
        </Specimen>

        <Specimen
          name="Ticket"
          classes=".ticket, .ticket-badge"
          note="Badge, title, number and group. Large on a detail page, default in a list, small in options. The number links to Odoo, the title to the detail page."
        >
          <div className={styles.specimen__row}>
            <TicketBadge type="helpdesk" />
            <TicketBadge type="project" />
          </div>
          <Ticket
            type="helpdesk"
            size="large"
            title="Excel export fails"
            number={<TicketNumber number="5218" href="https://example.com" label="Open HD 5218 in Odoo (new tab)" />}
            project="Support"
          />
          <Ticket
            type="project"
            size="default"
            title="Relaunch of the start page"
            to="/components"
            number={<TicketNumber number="8797" />}
            project="Website"
            activity={<Time isoString="2026-12-04T09:00:00+01:00" format="relative" />}
            meta={[<Tag key="stage">In Bearbeitung</Tag>]}
          />
          <Ticket
            type="project"
            size="default"
            isMuted
            title="Archived ticket"
            number={<TicketNumber number="8611" />}
            project="Website"
          />
          <Ticket type="helpdesk" size="small" isInline title="Login page is blank" number={<TicketNumber number="5190" />} project="Support" />
        </Specimen>

        <Specimen
          name="Picker"
          classes=".picker, .option-list"
          note="Choice inside a dialog: entries on the left, options on the right. On mobile the entries become a bar on top."
        >
          <PickerDemo />
        </Specimen>

        <Specimen name="Rich text" classes=".rich-text" note="Formatted text from Odoo, only with HTML the API has cleaned.">
          <RichText html={RICH_TEXT} />
        </Specimen>

        <Specimen name="Menu and popover" classes=".menu, .popover" note="Floating area in the muted theme, without shadow and border.">
          <MenuPopoverDemo />
        </Specimen>

        <Specimen name="Toast" classes=".toast" note="Bottom center in the dark theme, disappears after about 4 s; with an action it stays 7 s.">
          <ToastDemo />
        </Specimen>

        <Specimen name="Empty state" classes=".empty-state">
          <EmptyState>Nothing waiting. Requests from Claude Code appear here.</EmptyState>
        </Specimen>

        <Specimen name="Card" classes=".card" note="Large icon on top, for an overview of areas.">
          <div className={styles.specimen__row}>
            <Card icon={ClockIcon}>
              <h4>Timesheet</h4>
            </Card>
          </div>
        </Specimen>

        <Specimen name="Data table" classes=".data-table" note="Zebra rows instead of lines. Stacks into cards on small screens.">
          <DataTable>
            <thead>
              <tr>
                <DataTableHead>Time</DataTableHead>
                <DataTableHead>Tool</DataTableHead>
                <DataTableHead>Result</DataTableHead>
                <DataTableHead isWide>Details</DataTableHead>
              </tr>
            </thead>
            <tbody>
              <tr>
                <DataTableCell label="Time" isNowrap>
                  Today, 18:13
                </DataTableCell>
                <DataTableCell label="Tool">
                  <code>ticket_access_add_note</code>
                </DataTableCell>
                <DataTableCell label="Result">
                  <Result icon={CheckIcon}>OK</Result>
                </DataTableCell>
                <DataTableCell label="Details">Testfälle dokumentiert</DataTableCell>
              </tr>
              <tr>
                <DataTableCell label="Time" isNowrap>
                  Today, 18:05
                </DataTableCell>
                <DataTableCell label="Tool">
                  <DataTableApp icon={WrenchIcon}>Claude Code</DataTableApp>
                </DataTableCell>
                <DataTableCell label="Result">
                  <Result icon={CircleAlertIcon} isFailed>
                    Failed
                  </Result>
                </DataTableCell>
                <DataTableCell label="Details" isError>
                  export-komplett.zip ist größer als 5 MB.
                </DataTableCell>
              </tr>
            </tbody>
          </DataTable>
        </Specimen>
      </Section>
    </AppShell>
  );
}
