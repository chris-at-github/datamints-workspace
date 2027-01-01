import { ArchiveIcon, ArchiveRestoreIcon, RefreshCwIcon, Trash2Icon, UploadIcon } from "lucide-react";
import { useEffect, useId, useRef, useState } from "react";
import { Navigate, useNavigate, useRevalidator } from "react-router";
import { ActionBar, ActionBarNote } from "@/components/ActionBar/ActionBar";
import { Alert } from "@/components/Alert/Alert";
import { BackLink } from "@/components/BackLink/BackLink";
import { Button } from "@/components/Button";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Composer, ComposerGroup, ComposerHeader } from "@/components/Composer/Composer";
import { DetailHeader } from "@/components/DetailHeader/DetailHeader";
import { Field } from "@/components/Field";
import { Panel } from "@/components/Panel/Panel";
import { Section, SectionHeading } from "@/components/Section/Section";
import { Tag } from "@/components/Tag/Tag";
import { Ticket } from "@/components/Ticket/Ticket";
import { useToast } from "@/components/Toast/Toast";
import { ApiError } from "@/lib/api";
import { loadClaudeCallsOfDraft } from "@/lib/claude";
import {
  type CreatedTicket,
  createTicketFromDraft,
  deleteDraft,
  linkDraft,
  loadDraft,
  MAX_TITLE_LENGTH,
  reopenDraft,
  type TicketDraft,
  UNTITLED,
} from "@/lib/ticket-drafts";
import { ticketErrorMessage } from "@/lib/ticket-errors";
import { transferFiles, uploadDraftFile } from "@/lib/ticket-files";
import { getTicketPath } from "@/lib/tickets";
import { ClaudeActivity } from "@/modules/ClaudeActivity/ClaudeActivity";
import { MarkdownField } from "@/modules/MarkdownField/MarkdownField";
import { useFileUpload } from "@/modules/TicketFiles/use-file-upload";
import { DeleteDraft } from "./DeleteDraft";
import { DraftFiles } from "./DraftFiles";
import { DraftPreparation } from "./DraftPreparation";
import { DraftTarget } from "./DraftTarget";
import { RawText } from "./RawText";
import { UnclearDraft } from "./UnclearDraft";
import { useDraft } from "./use-draft";
import { usePreparation } from "./use-preparation";
import styles from "./TicketDraft.module.css";

const WARNINGS: Record<CreatedTicket["warnings"][number], string> = {
  sale_line_missing: "Check the sale order line in Odoo.",
  not_in_project_views: "The subtask does not show in the views of the project.",
};

const areTransferred = (ticket: CreatedTicket) =>
  transferFiles(ticket).then(
    (result) => result.files.length === 0,
    () => false,
  );

const ERRORS_SHOWN_AS_STATE = ["creation_unclear", "ticket_not_read"];

// Prepares a ticket and creates it in Odoo. Every field saves itself when it is left.
export function TicketDraftEditor({ draft: initialDraft }: { draft: TicketDraft }) {
  const navigate = useNavigate();
  const { revalidate } = useRevalidator();
  const { showToast } = useToast();
  const { draft, error: saveError, isOutdated, hasEdits, edit, save, saveTexts, getDraft, resolveConflict, replaceDraft, replaceTexts, discard } =
    useDraft(initialDraft);
  const preparation = usePreparation({ draft, saveTexts, replaceTexts, getDraft });
  // Apart from the draft: the answer to a save could be older than an upload.
  const [files, setFiles] = useState(initialDraft.files);
  const upload = useFileUpload((file) => uploadDraftFile(initialDraft.id, file));
  const [isPending, setIsPending] = useState(false);
  const [actionError, setActionError] = useState<unknown>(null);
  const headingId = useId();
  const resultRef = useRef<HTMLDivElement>(null);
  const [failures, setFailures] = useState(0);
  const textsRef = useRef<HTMLElement>(null);
  // Claude may have done more meanwhile.
  const [reloads, setReloads] = useState(0);
  const saveErrorRef = useRef<HTMLDivElement>(null);
  const [refusedSaves, setRefusedSaves] = useState(0);

  // The button that had the focus was disabled or is gone. After rendering, so the message scrolls into view.
  useEffect(() => {
    if (failures > 0) {
      resultRef.current?.focus();
    }
  }, [failures]);

  // The message is at the top of the page, far from the button that needed the save.
  useEffect(() => {
    if (refusedSaves > 0) {
      saveErrorRef.current?.focus();
    }
  }, [refusedSaves]);

  const isOpen = draft.state === "open";
  const isBusy = isPending || preparation.run !== null;
  const isLocked = !isOpen || isBusy;

  // E.g. an old link: the draft has become a ticket.
  if (draft.ticket) {
    return <Navigate to={getTicketPath(draft.ticket)} replace />;
  }

  // The page shows the error, see saveError.
  const ignoreError = () => undefined;
  const leaveField = () => void saveTexts().catch(ignoreError);

  async function setArchived(archived: boolean) {
    await save({ archived });
    showToast(
      archived
        ? { title: "Archived", action: { children: "Undo", onClick: () => void undoArchive().catch(ignoreError) } }
        : { title: "Restored" },
    );
  }

  // The user may be on the list by now, which has to load again.
  async function undoArchive() {
    await setArchived(false);
    await revalidate();
  }

  async function run(action: () => Promise<void>) {
    setIsPending(true);
    setActionError(null);

    try {
      await action();
    } catch (reason) {
      // The draft may have another state now, e.g. "unclear".
      const isReloaded = await loadDraft(draft.id).then(
        (reloaded) => {
          replaceDraft(reloaded);
          setFiles(reloaded.files);
          setReloads((count) => count + 1);

          return true;
        },
        () => false,
      );

      // The new state already tells what happened.
      if (!isReloaded || !(reason instanceof ApiError) || !ERRORS_SHOWN_AS_STATE.includes(reason.code ?? "")) {
        setActionError(reason);
      }

      setFailures((count) => count + 1);
    }

    setIsPending(false);
  }

  async function openTicket(ticket: CreatedTicket) {
    const notes = ticket.warnings.map((warning) => WARNINGS[warning]);

    // The ticket exists either way. Its page shows the files that did not arrive.
    if (files.length > 0 && !(await areTransferred(ticket))) {
      notes.push("Not all files were transferred.");
    }

    discard();
    showToast({ title: "Ticket created in Odoo", description: notes.length > 0 ? notes.join(" ") : undefined });
    await navigate(getTicketPath(ticket), { replace: true });
  }

  async function handleCreate() {
    setIsPending(true);

    try {
      await saveTexts();
    } catch {
      // Never create a ticket from an older text; the page shows the error.
      setIsPending(false);
      setRefusedSaves((count) => count + 1);

      return;
    }

    await run(async () => openTicket(await createTicketFromDraft(getDraft())));
  }

  async function handleConflict(keepsEdits: boolean) {
    setIsPending(true);
    const current = await resolveConflict(keepsEdits);

    if (current !== null) {
      setFiles(current.files);
      setReloads((count) => count + 1);
    }

    setIsPending(false);
    // The button that had the focus is gone.
    textsRef.current?.focus({ preventScroll: true });
  }

  const handleDelete = () =>
    run(async () => {
      await deleteDraft(draft.id);
      discard();
      showToast({ title: "Draft deleted" });
      await navigate(draft.archived ? "/tickets/archive" : "/tickets", { replace: true });
    });

  const missing = !draft.title.trim() ? "Title missing" : !draft.parent && !draft.target ? "Team or project missing" : "";
  const group = draft.parent?.group ?? draft.target?.name;

  return (
    <>
      <DetailHeader
        back={<BackLink to={draft.archived ? "/tickets/archive" : "/tickets"}>{draft.archived ? "Archive" : "Tickets"}</BackLink>}
        ticket={
          <Ticket
            type={draft.parent?.type ?? draft.target?.type}
            size="large"
            title={draft.title.trim() || UNTITLED}
            titleAs="h1"
            titleLang={draft.title.trim() ? "de" : undefined}
            project={group}
            meta={[<Tag key="draft">Draft</Tag>, draft.byAssistant && <Tag key="claude">Claude</Tag>].filter(Boolean)}
          />
        }
        actions={
          isOpen && (
            <>
              <Button
                icon={draft.archived ? ArchiveRestoreIcon : ArchiveIcon}
                disabled={isBusy}
                onClick={() => void setArchived(!draft.archived).catch(ignoreError)}
              >
                {draft.archived ? "Restore" : "Archive"}
              </Button>
              <DeleteDraft
                trigger={
                  <Button variant="ghost" icon={Trash2Icon} disabled={isBusy}>
                    Delete
                  </Button>
                }
                onDelete={() => void handleDelete()}
              />
            </>
          )
        }
      >
        {saveError !== null && (
          <div ref={saveErrorRef} role="group" aria-label="Not saved" tabIndex={-1} className={styles["save-error"]}>
            <Alert variant="error">
              Not saved. {isOutdated ? "The draft was changed elsewhere." : ticketErrorMessage(saveError)}
            </Alert>
            {isOutdated && (
              <ActionBar isStatic>
                {hasEdits && (
                  <Button disabled={isBusy} onClick={() => void handleConflict(true)}>
                    Keep my text
                  </Button>
                )}
                <Button disabled={isBusy} onClick={() => void handleConflict(false)}>
                  Load new version
                </Button>
              </ActionBar>
            )}
          </div>
        )}
      </DetailHeader>
      <Section ref={textsRef} aria-label="Texts" tabIndex={-1}>
        <Panel>
          <Composer>
            <Field>
              <Field.Label>Title</Field.Label>
              <Field.Control
                lang="de"
                autoComplete="off"
                maxLength={MAX_TITLE_LENGTH}
                readOnly={isLocked}
                value={draft.title}
                onValueChange={(value) => edit("title", value)}
                onBlur={leaveField}
              />
            </Field>
            <MarkdownField
              label="Description"
              hint="Markdown. Visible to the customer."
              value={draft.description}
              isReadOnly={isLocked}
              onChange={(value) => edit("description", value)}
              onLeave={leaveField}
            />
            <MarkdownField
              label="Internal description"
              isCompact
              value={draft.internalDescription}
              isReadOnly={isLocked}
              onChange={(value) => edit("internalDescription", value)}
              onLeave={leaveField}
            />
          </Composer>
        </Panel>
        {draft.rawText && <RawText>{draft.rawText}</RawText>}
      </Section>
      {isOpen && <DraftPreparation draft={draft} isDisabled={isPending} preparation={preparation} />}
      <DraftFiles
        files={files}
        upload={upload}
        isLocked={isLocked}
        onAdd={(added) => setFiles((current) => [...current, ...added])}
        onRemove={(removed) => setFiles((current) => current.filter(({ id }) => id !== removed.id))}
      />
      <Section aria-labelledby={headingId}>
        <Panel>
          <ComposerHeader>
            <SectionHeading id={headingId}>Create in Odoo</SectionHeading>
          </ComposerHeader>
          <Composer>
            <DraftTarget
              draft={draft}
              isDisabled={isLocked}
              onChoose={(target) => void save({ target }).catch(ignoreError)}
            />
            <Field.Set legend="Options">
              {draft.rawText && (
                <CheckboxField
                  checked={draft.includeRawText}
                  disabled={isLocked}
                  onCheckedChange={(includeRawText) => void save({ includeRawText }).catch(ignoreError)}
                >
                  Append the raw text, visible to the customer
                </CheckboxField>
              )}
              <CheckboxField
                checked={draft.releaseTicket}
                disabled={isLocked}
                onCheckedChange={(releaseTicket) => void save({ releaseTicket }).catch(ignoreError)}
              >
                Release for Claude
              </CheckboxField>
            </Field.Set>
            <ComposerGroup ref={resultRef} role="group" aria-labelledby={headingId} tabIndex={-1}>
              {actionError !== null && <Alert variant="error">{ticketErrorMessage(actionError)}</Alert>}
              {draft.state === "unclear" && (
                <UnclearDraft
                  draft={draft}
                  isPending={isPending}
                  onLink={(ticketId) => void run(async () => openTicket(await linkDraft(draft.id, ticketId)))}
                  onReopen={() =>
                    void run(async () => {
                      await reopenDraft(draft.id);
                      replaceDraft(await loadDraft(draft.id));
                    })
                  }
                />
              )}
              {draft.state === "creating" && (
                <>
                  <Alert>The ticket is being created.</Alert>
                  <ActionBar isStatic>
                    <Button
                      icon={RefreshCwIcon}
                      isLoading={isPending}
                      onClick={() => void run(async () => replaceDraft(await loadDraft(draft.id)))}
                    >
                      Check again
                    </Button>
                  </ActionBar>
                </>
              )}
              {draft.state === "created" && (
                <>
                  <Alert variant="warning">The ticket exists in Odoo, but is not in your list yet.</Alert>
                  <ActionBar isStatic>
                    <Button variant="primary" icon={RefreshCwIcon} isLoading={isPending} onClick={() => void handleCreate()}>
                      Open ticket
                    </Button>
                  </ActionBar>
                </>
              )}
              {isOpen && (
                <ActionBar isStatic>
                  <Button
                    variant="primary"
                    icon={UploadIcon}
                    isLoading={isPending}
                    disabled={missing !== "" || upload.isUploading || preparation.run !== null}
                    aria-describedby={`${headingId}-note`}
                    onClick={() => void handleCreate()}
                  >
                    Create in Odoo
                  </Button>
                  <ActionBarNote id={`${headingId}-note`}>{missing}</ActionBarNote>
                </ActionBar>
              )}
            </ComposerGroup>
          </Composer>
        </Panel>
      </Section>
      <ClaudeActivity key={reloads} load={() => loadClaudeCallsOfDraft(draft.id)} />
    </>
  );
}
