import type { ReactNode, RefObject } from "react";
import { Alert } from "@/components/Alert/Alert";
import { CheckboxField } from "@/components/Checkbox/Checkbox";
import { Field, fieldLabelHintClassName } from "@/components/Field";
import { MAX_INSTRUCTION_LENGTH, MAX_TEXT_LENGTH } from "@/lib/ticket-drafts";
import styles from "./TicketInput.module.css";
import type { AiInput } from "./use-ai-input";

export type TicketInputFieldsProps = {
  input: AiInput;
  label: string;
  // The ref is typed by Field.Control, the element is the text area.
  textRef: RefObject<HTMLInputElement | null>;
  isLocked: boolean;
  // Older messages are left out.
  isConversationTooLong: boolean;
  // Between the text and the AI, e.g. files.
  children?: ReactNode;
};

// A text that goes to Odoo, improved by the AI unless that is switched off.
export function TicketInputFields({ input, label, textRef, isLocked, isConversationTooLong, children }: TicketInputFieldsProps) {
  const { text, setText, instruction, setInstruction, usesAi, setUsesAi } = input;

  return (
    <div className={styles.fields}>
      <Field>
        <Field.Label>{label}</Field.Label>
        <Field.Textarea
          ref={textRef}
          lang="de"
          className={styles.text}
          isCompact
          rows={4}
          maxLength={MAX_TEXT_LENGTH}
          readOnly={isLocked}
          value={text}
          onValueChange={setText}
        />
      </Field>
      {children}
      <CheckboxField checked={usesAi} disabled={isLocked} onCheckedChange={setUsesAi}>
        Improve with AI
      </CheckboxField>
      <Field disabled={!usesAi}>
        <Field.Label>
          Instruction <span className={fieldLabelHintClassName}>optional</span>
        </Field.Label>
        <Field.Textarea
          lang="de"
          isCompact
          rows={2}
          maxLength={MAX_INSTRUCTION_LENGTH}
          readOnly={isLocked}
          value={instruction}
          onValueChange={setInstruction}
        />
      </Field>
      {usesAi && isConversationTooLong && <Alert>The conversation is long. The AI does not get the oldest messages.</Alert>}
    </div>
  );
}
