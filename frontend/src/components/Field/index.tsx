import {
  Field as FieldRoot,
  FieldControl,
  FieldError,
  FieldHint,
  FieldLabel,
  FieldTextarea,
} from "./Field";
import { FieldHeader, FieldRow, FieldSet, FieldSetError, FieldSetHint, FieldTools, FieldValue } from "./FieldLayout";
import { Select } from "./Select";

export type {
  FieldControlProps,
  FieldErrorProps,
  FieldHintProps,
  FieldLabelProps,
  FieldProps,
  FieldTextareaProps,
} from "./Field";
export type { FieldSetProps } from "./FieldLayout";
export type { SelectProps } from "./Select";
export {
  fieldLabelButtonClassName,
  fieldLabelHintClassName,
  fieldLabelTagClassName,
  fieldToggleClassName,
} from "./field-class-names";

export const Field = Object.assign(FieldRoot, {
  Label: FieldLabel,
  Hint: FieldHint,
  Error: FieldError,
  Control: FieldControl,
  Textarea: FieldTextarea,
  Select,
  Header: FieldHeader,
  Tools: FieldTools,
  Value: FieldValue,
  Row: FieldRow,
  Set: FieldSet,
  SetHint: FieldSetHint,
  SetError: FieldSetError,
});
