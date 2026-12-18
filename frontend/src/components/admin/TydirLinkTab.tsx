import { Alert, Button, Paper, Stack, Typography } from '@mui/material'
import { OpenInNew } from '@mui/icons-material'
import { TYDIR_URL, tydirHref } from '../../constants/tydir'

/**
 * Where TYDAL's own people screens were: people, organizations and roles are
 * managed in TYDIR, the Eonity account directory (docs/architecture/TYDIR.md),
 * and reach TYDAL through its events.
 */
function TydirLinkTab({ title, text, path, button }: { title: string; text: string; path: string; button: string }) {
  if (!TYDIR_URL) {
    return <Alert severity="warning">This TYDAL has no account directory set (VITE_TYDIR_URL).</Alert>
  }

  return (
    <Paper variant="outlined" sx={{ p: 3, maxWidth: 640 }}>
      <Stack spacing={1.5} alignItems="flex-start">
        <Typography variant="subtitle1" sx={{ fontWeight: 700 }}>{title}</Typography>
        <Typography variant="body2" color="text.secondary">{text}</Typography>
        <Button variant="contained" endIcon={<OpenInNew sx={{ fontSize: '1rem' }} />} href={tydirHref(path)}>
          {button}
        </Button>
      </Stack>
    </Paper>
  )
}

export default TydirLinkTab
