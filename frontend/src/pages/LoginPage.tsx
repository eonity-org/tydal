import { useState, useEffect } from 'react'
import {
  Box,
  Stack,
  Typography,
  Paper,
  Alert,
} from '@mui/material'
import Button from '../components/ui/Button'
import { TYDIR_URL, tydirHref } from '../constants/tydir'
import tydalLogo from '../assets/tydal-logo.png'

/**
 * TYDAL's sign-in: through TYDIR, the Eonity account directory
 * (docs/architecture/TYDIR.md). TYDAL has no passwords of its own; TYDIR's
 * Open TYDAL comes back through /enter (EnterPage).
 */
function LoginPage() {
  const [info, setInfo] = useState<string | null>(null)

  // Surface a friendly notice when the user landed here from an expired session.
  useEffect(() => {
    try {
      if (sessionStorage.getItem('tydal:auth_reason') === 'expired') {
        setInfo('Your session expired. Please sign in again.')
        sessionStorage.removeItem('tydal:auth_reason')
      }
    } catch { /* sessionStorage unavailable */ }
  }, [])

  return (
    <Box
      sx={{
        minHeight: '100vh',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        bgcolor: 'grey.50',
      }}
    >
      <Paper
        elevation={0}
        sx={{
          width: '100%',
          maxWidth: 400,
          p: 4,
          mx: 2,
          border: '1px solid',
          borderColor: 'divider',
        }}
      >
        <Stack spacing={3}>
          {/* Logo. The PNG is 140 px tall: shown at exactly half, it stays crisp
              on 1x screens and maps pixel for pixel on Retina. (The SVG's thin line
              showed artifacts in Chrome at this size.) */}
          <Box sx={{ textAlign: 'center' }}>
            <Box
              component="img"
              src={tydalLogo}
              alt="TYDAL"
              sx={{ height: 70, width: 'auto', display: 'block', mx: 'auto', mb: 1.5 }}
            />
            <Typography variant="body2" color="text.secondary">
              The typed Digital Asset Layer
            </Typography>
          </Box>

          {/* Session-expiry / informational notice */}
          {info && (
            <Alert severity="info" onClose={() => setInfo(null)}>
              {info}
            </Alert>
          )}


          {/* People sign in through TYDIR, the Eonity account directory (docs/architecture/TYDIR.md). */}
          {TYDIR_URL ? (
            <Button variant="contained" fullWidth sx={{ py: 1.5 }} href={tydirHref('/')}>
              Sign in with your Eonity account
            </Button>
          ) : (
            <Alert severity="warning">
              This TYDAL has no account directory set: set VITE_TYDIR_URL to TYDIR's address.
            </Alert>
          )}

          <Typography variant="caption" color="text.secondary" sx={{ textAlign: 'center' }}>
            One account for TYDAL and TYKERF.
          </Typography>
        </Stack>
      </Paper>
    </Box>
  )
}

export default LoginPage
