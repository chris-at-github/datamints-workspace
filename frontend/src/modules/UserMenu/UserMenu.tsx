import { UserIcon } from "lucide-react";
import { Link, useNavigate } from "react-router";
import { Menu } from "@/components/Menu";
import { NavigationButton } from "@/components/Navigation/Navigation";
import { useToast } from "@/components/Toast/Toast";
import { signOut } from "@/lib/session";

// The signed-in user in the sidebar, with settings and sign-out.
export function UserMenu({ name }: { name: string }) {
  const navigate = useNavigate();
  const { showToast } = useToast();

  async function handleSignOut() {
    try {
      await signOut();
    } catch {
      showToast({ title: "The sign-out failed", description: "Try again in a moment.", type: "error" });
      return;
    }

    await navigate("/login");
  }

  return (
    <Menu>
      <Menu.Trigger render={<NavigationButton icon={UserIcon} label={name} />} />
      <Menu.Popup side="top" align="start">
        <Menu.LinkItem render={<Link to="/settings" />} closeOnClick>
          Settings
        </Menu.LinkItem>
        <Menu.Item onClick={handleSignOut}>Sign out</Menu.Item>
      </Menu.Popup>
    </Menu>
  );
}
