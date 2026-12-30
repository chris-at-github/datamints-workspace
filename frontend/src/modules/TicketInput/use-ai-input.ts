import { useState } from "react";

// What every answer of the AI has in common.
export type AiAnswer = {
  // Speaks against writing the version of the AI, empty if nothing does.
  contradiction: string;
  // Smaller hints for the author.
  feedback: string;
};

export type AiInputOptions = {
  // The text before anything is typed.
  text?: string;
  // Improves the text by default.
  usesAi?: boolean;
};

// The text of a dialog and what the AI made of it. An answer stays until something it is based on
// changes, so a failed request to Odoo never needs another run.
export function useAiInput<Answer extends AiAnswer>({ text: initialText = "", usesAi: initialUsesAi = true }: AiInputOptions = {}) {
  const [typedText, setTypedText] = useState<string | null>(null);
  const [instruction, setInstruction] = useState("");
  const [usesAi, setUsesAi] = useState(initialUsesAi);
  const [answer, setAnswer] = useState<Answer | null>(null);
  // open: the contradiction is shown and waits for a decision.
  const [decision, setDecision] = useState<"none" | "open" | "accepted">("none");
  const [isAsking, setIsAsking] = useState(false);
  const text = typedText ?? initialText;

  function forgetAnswer() {
    setAnswer(null);
    setDecision("none");
  }

  return {
    text,
    setText(value: string) {
      setTypedText(value);
      forgetAnswer();
    },
    instruction,
    setInstruction(value: string) {
      setInstruction(value);
      forgetAnswer();
    },
    usesAi,
    setUsesAi(value: boolean) {
      setUsesAi(value);
      forgetAnswer();
    },
    isAsking,
    // The answer the author has to decide about, null if there is none.
    contradiction: decision === "open" ? answer : null,
    // For a retry that needs no text.
    feedback: answer?.feedback ?? "",
    // Back to the own text.
    back: () => setDecision("none"),
    forgetAnswer,
    // Drops what was typed.
    revert() {
      setTypedText(null);
      setInstruction("");
      forgetAnswer();
    },
    // Asks the AI, unless there is an answer. Returns null if the author has to decide first; asking
    // again while the contradiction is shown means that the answer is accepted.
    async ask(run: () => Promise<Answer>, isFresh = false): Promise<Answer | null> {
      let current = isFresh ? null : answer;

      if (current && decision === "open") {
        setDecision("accepted");

        return current;
      }

      if (!current) {
        setIsAsking(true);

        try {
          current = await run();
        } finally {
          setIsAsking(false);
        }

        setAnswer(current);
      } else if (decision === "accepted") {
        return current;
      }

      setDecision(current.contradiction ? "open" : "none");

      return current.contradiction ? null : current;
    },
  };
}

export type AiInput = Pick<
  ReturnType<typeof useAiInput>,
  "text" | "setText" | "instruction" | "setInstruction" | "usesAi" | "setUsesAi"
>;
